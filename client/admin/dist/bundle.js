(function () {
    'use strict';

    /**
     * Crop coordinates use the oriented image dimensions, not CSS/display pixels.
     */
    function cropGeometry(width, height, zoom, centerX = 0.5, centerY = 0.5) {
        if (![width, height, zoom, centerX, centerY].every(Number.isFinite)
            || width <= 0 || height <= 0 || zoom < 1 || zoom > 4) {
            throw new RangeError('Invalid avatar crop geometry');
        }
        const side = Math.min(width, height) / zoom;
        const left = Math.max(0, Math.min(width - side, centerX * width - side / 2));
        const top = Math.max(0, Math.min(height - side, centerY * height - side / 2));
        return {
            left, top, side,
            centerX: (left + side / 2) / width,
            centerY: (top + side / 2) / height,
            crop: { x: left / width, y: top / height, size: side / Math.min(width, height) },
        };
    }

    /**
     * A native, upload-only editor. Avatar actions never submit the surrounding CMS form.
     */
    class AvatarEditor {
        constructor(element) {
            this.element = element;
            this.config = JSON.parse(element.dataset.avatarConfig);
            this.listeners = new AbortController();
            this.pending = null;
            this.objectURL = null;
            this.busy = false;
            this.destroyed = false;
            this.bindElements();
            if (this.choose) {
                this.bindEvents();
            }
        }

        bindElements() {
            const find = (name) => this.element.querySelector(`.contact-avatar__${name}`);
            ['choose', 'file', 'remove', 'image', 'silhouette', 'status', 'dialog', 'viewport',
                'zoom', 'confirm', 'cancel'].forEach((name) => { this[name] = find(name); });
            this.cropImage = find('crop-image');
            this.cropStatus = find('crop-status');
            this.choose = this.choose?.matches('button') ? this.choose : null;
            if (this.file) {
                this.file.accept = this.config.accept;
            }
        }

        on(element, event, callback) {
            element.addEventListener(event, callback, { signal: this.listeners.signal });
        }

        bindEvents() {
            this.on(this.choose, 'click', () => this.file.click());
            this.on(this.file, 'change', () => this.selectFile());
            this.on(this.remove, 'click', () => this.submit('remove'));
            this.on(this.confirm, 'click', () => this.submit('upload'));
            this.on(this.cancel, 'click', () => this.dialog.close());
            this.on(this.dialog, 'cancel', (event) => { if (this.busy) event.preventDefault(); });
            this.on(this.dialog, 'close', () => this.closeCrop());
            this.on(this.zoom, 'input', () => this.renderCrop());
            this.on(this.viewport, 'keydown', (event) => this.moveWithKeys(event));
            this.bindPointer();
            this.resize = new ResizeObserver(() => { if (this.dialog.open) this.renderCrop(); });
            this.resize.observe(this.viewport);
        }

        bindPointer() {
            this.on(this.viewport, 'pointerdown', (event) => {
                if (this.busy || !event.isPrimary || event.button !== 0) return;
                this.drag = { id: event.pointerId, x: event.clientX, y: event.clientY };
                this.viewport.setPointerCapture(event.pointerId);
                this.viewport.focus();
                event.preventDefault();
            });
            this.on(this.viewport, 'pointermove', (event) => this.dragImage(event));
            ['pointerup', 'pointercancel', 'lostpointercapture'].forEach((type) => {
                this.on(this.viewport, type, () => { this.drag = null; });
            });
        }

        async selectFile() {
            const file = this.file.files[0];
            this.file.value = '';
            if (!file || this.busy) return;
            this.status.textContent = '';
            if (!this.isValidFile(file)) {
                this.status.textContent = this.config.labels.imageError;
                return;
            }
            this.setBusy(true);
            try {
                await this.openCrop(file);
            } catch (error) {
                this.releaseImage();
                this.status.textContent = this.config.labels.imageError;
            } finally {
                if (!this.destroyed) this.setBusy(false);
            }
        }

        isValidFile(file) {
            const extension = `.${file.name.split('.').pop().toLowerCase()}`;
            const limit = this.config.limits[extension];
            return this.config.accept.split(',').includes(extension)
                && file.size > 0 && (limit === null || file.size < limit);
        }

        async openCrop(file) {
            this.releaseImage();
            this.objectURL = URL.createObjectURL(file);
            this.cropImage.src = this.objectURL;
            await this.cropImage.decode();
            if (this.destroyed) return;
            this.selectedFile = file;
            this.width = this.cropImage.naturalWidth;
            this.height = this.cropImage.naturalHeight;
            this.centerX = 0.5;
            this.centerY = 0.5;
            this.zoom.value = '1';
            this.cropStatus.textContent = '';
            this.dialog.showModal();
            this.renderCrop();
            this.viewport.focus();
        }

        geometry() {
            return cropGeometry(this.width, this.height, Number(this.zoom.value), this.centerX, this.centerY);
        }

        renderCrop() {
            if (!this.selectedFile || !this.dialog.open) return;
            const geometry = this.geometry();
            this.centerX = geometry.centerX;
            this.centerY = geometry.centerY;
            const scale = this.viewport.clientWidth / geometry.side;
            this.cropImage.style.width = `${this.width * scale}px`;
            this.cropImage.style.height = `${this.height * scale}px`;
            this.cropImage.style.transform = `translate(${-geometry.left * scale}px, ${-geometry.top * scale}px)`;
        }

        dragImage(event) {
            if (!this.drag || this.drag.id !== event.pointerId || this.busy) return;
            const scale = this.viewport.clientWidth / this.geometry().side;
            this.centerX -= (event.clientX - this.drag.x) / scale / this.width;
            this.centerY -= (event.clientY - this.drag.y) / scale / this.height;
            this.drag.x = event.clientX;
            this.drag.y = event.clientY;
            this.renderCrop();
        }

        moveWithKeys(event) {
            const directions = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
            const direction = directions[event.key];
            if (!direction || this.busy) return;
            event.preventDefault();
            const step = this.geometry().side / (event.shiftKey ? 10 : 50);
            this.centerX -= direction[0] * step / this.width;
            this.centerY -= direction[1] * step / this.height;
            this.renderCrop();
        }

        async submit(action) {
            if (this.busy || (action === 'upload' && !this.selectedFile)) return;
            this.setBusy(true);
            const status = action === 'upload' ? this.cropStatus : this.status;
            status.textContent = this.config.labels[action === 'upload' ? 'uploading' : 'removing'];
            this.pending = new AbortController();
            let saved = false;
            try {
                const result = await this.request(action, this.pending.signal);
                if (!this.destroyed) {
                    this.applyResult(result);
                    saved = true;
                }
            } catch (error) {
                if (!this.destroyed) status.textContent = error.message || this.config.labels.error;
            } finally {
                this.pending = null;
                if (!this.destroyed) {
                    this.setBusy(false);
                    if (!this.dialog.open) this.choose.focus();
                }
            }
            if (saved && !this.destroyed) this.notifySuccess(action);
        }

        payload(action) {
            const body = new FormData();
            body.append(this.config.tokenName, this.config.tokenValue);
            if (action === 'upload') {
                body.append('Upload', this.selectedFile);
                body.append('Crop', JSON.stringify(this.geometry().crop));
            }
            return body;
        }

        async request(action, signal) {
            const response = await fetch(this.config[`${action}URL`], {
                method: 'POST', credentials: 'same-origin', signal,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: this.payload(action),
            });
            const result = response.headers.get('Content-Type')?.includes('application/json')
                ? await response.json() : null;
            if (!response.ok || !result || typeof result.url !== 'string') {
                throw new Error(typeof result?.message === 'string' ? result.message : this.config.labels.error);
            }
            return result;
        }

        applyResult(result) {
            if (result.url) this.image.src = result.url;
            else this.image.removeAttribute('src');
            this.image.hidden = !result.url;
            this.silhouette.toggleAttribute('hidden', Boolean(result.url));
            this.remove.hidden = !result.url;
            this.status.textContent = '';
            this.cropStatus.textContent = '';
            if (this.dialog.open) this.dialog.close();
        }

        notifySuccess(action) {
            if (typeof globalThis.window?.jQuery?.noticeAdd !== 'function') {
                console.error('Contact avatar saved, but the Silverstripe CMS notification API is unavailable.');
                return;
            }
            window.jQuery.noticeAdd({
                text: this.config.labels[action === 'upload' ? 'saved' : 'removed'],
                type: 'success',
                stayTime: 5000,
                inEffect: { left: '0', opacity: 'show' },
            });
        }

        setBusy(busy) {
            this.busy = busy;
            this.element.setAttribute('aria-busy', String(busy));
            [this.choose, this.file, this.remove, this.confirm, this.cancel, this.zoom]
                .filter(Boolean).forEach((control) => { control.disabled = busy; });
        }

        closeCrop() {
            this.drag = null;
            this.releaseImage();
            this.choose?.focus();
        }

        releaseImage() {
            if (this.objectURL) URL.revokeObjectURL(this.objectURL);
            this.objectURL = null;
            this.selectedFile = null;
            this.cropImage?.removeAttribute('src');
        }

        destroy() {
            this.destroyed = true;
            this.pending?.abort();
            this.listeners.abort();
            this.resize?.disconnect();
            if (this.dialog?.open) this.dialog.close();
            this.releaseImage();
        }
    }

    if (typeof window !== 'undefined' && window.jQuery) {
        window.jQuery.entwine('ss', ($) => {
            $('.contact-avatar').entwine({
                onmatch() {
                    this.data('avatarEditor', new AvatarEditor(this[0]));
                    this._super();
                },
                onunmatch() {
                    this.data('avatarEditor')?.destroy();
                    this._super();
                },
            });
        });
    }

})();
