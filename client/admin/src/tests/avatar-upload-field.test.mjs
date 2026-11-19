import assert from 'node:assert/strict';
import { afterEach, beforeEach, mock, test } from 'node:test';
import { AvatarEditor } from '../avatar-upload-field.js';

class Control extends EventTarget {
    constructor(name) {
        super();
        this.name = name;
        this.style = {};
        this.attributes = {};
        this.value = '1';
        this.clientWidth = 200;
        this.naturalWidth = 400;
        this.naturalHeight = 200;
        this.files = [];
    }

    matches(selector) { return selector === 'button' && this.name === 'choose'; }
    setAttribute(name, value) { this.attributes[name] = value; }
    removeAttribute(name) { delete this.attributes[name]; }
    hasAttribute(name) { return Object.hasOwn(this.attributes, name); }
    toggleAttribute(name, force) {
        const present = force ?? !this.hasAttribute(name);
        if (present) this.setAttribute(name, '');
        else this.removeAttribute(name);
        return present;
    }
    focus() { this.focused = true; }
    click() { this.clicked = true; }
    decode() { return Promise.resolve(); }
    showModal() { this.open = true; }
    setPointerCapture() {}
    close() {
        this.open = false;
        this.dispatchEvent(new Event('close'));
    }
}

let editor;
let controls;
let revoke;
let notices;

beforeEach(() => {
    controls = Object.fromEntries(['choose', 'file', 'remove', 'image', 'silhouette', 'status', 'dialog',
        'viewport', 'zoom', 'confirm', 'cancel', 'crop-image', 'crop-status'].map((name) => [name, new Control(name)]));
    const element = new Control('root');
    element.dataset = { avatarConfig: JSON.stringify({
        uploadURL: '/upload', removeURL: '/remove', tokenName: 'SecurityID', tokenValue: 'test-token',
        accept: '.jpg,.jpeg,.png,.webp', limits: { '.jpg': 10000, '.jpeg': 10000, '.png': 10000, '.webp': 10000 },
        labels: { error: 'Request failed', imageError: 'Invalid image', saved: 'Saved', removed: 'Removed' },
    }) };
    element.querySelector = (selector) => controls[selector.replace('.contact-avatar__', '')];
    mock.method(URL, 'createObjectURL', () => 'blob:avatar-test');
    revoke = mock.method(URL, 'revokeObjectURL', () => {});
    globalThis.ResizeObserver = class { observe() {} disconnect() {} };
    notices = mock.fn(() => {
        assert.ok(!controls.dialog.open, 'Close the crop dialog before displaying a CMS toast');
    });
    globalThis.window = { jQuery: { noticeAdd: notices } };
    editor = new AvatarEditor(element);
});

afterEach(() => {
    editor.destroy();
    mock.restoreAll();
    delete globalThis.ResizeObserver;
    delete globalThis.window;
});

async function selectImage() {
    controls.file.files = [new File(['image'], 'avatar.png', { type: 'image/png' })];
    await editor.selectFile();
}

test('clicking the avatar opens only the local file picker', () => {
    controls.choose.click = () => controls.choose.dispatchEvent(new Event('click'));
    controls.choose.click();
    assert.equal(controls.file.clicked, true);
    assert.equal(editor.config.attachURL, undefined);
});

test('selection opens crop without uploading; cancellation releases the source', async () => {
    const fetch = mock.method(globalThis, 'fetch', () => assert.fail('Selection must not upload'));
    await selectImage();
    assert.equal(controls.dialog.open, true);
    assert.equal(controls.file.value, '');
    assert.equal(editor.selectedFile.name, 'avatar.png');
    controls.dialog.close();
    assert.equal(editor.selectedFile, null);
    assert.equal(revoke.mock.callCount(), 1);
    assert.equal(fetch.mock.callCount(), 0);
    assert.equal(notices.mock.callCount(), 0);
    await selectImage();
    assert.equal(controls.dialog.open, true);
});

test('confirmation sends the original file, crop and CSRF token without other form fields', async () => {
    await selectImage();
    controls.zoom.value = '2';
    const file = editor.selectedFile;
    mock.method(globalThis, 'fetch', async (url, options) => {
        assert.equal(url, '/upload');
        assert.equal(options.body.get('Upload'), file);
        assert.deepEqual(JSON.parse(options.body.get('Crop')), { x: 0.375, y: 0.25, size: 0.5 });
        assert.equal(options.body.get('SecurityID'), 'test-token');
        assert.deepEqual([...options.body.keys()].sort(), ['Crop', 'SecurityID', 'Upload']);
        return Response.json({ url: '/assets/crop.png' });
    });
    await editor.submit('upload');
    assert.equal(controls.image.src, '/assets/crop.png');
    assert.equal(controls.silhouette.hasAttribute('hidden'), true);
    assert.equal(controls.dialog.open, false);
    assert.equal(controls.status.textContent, '');
    assert.equal(controls['crop-status'].textContent, '');
    assert.deepEqual(notices.mock.calls.map(({ arguments: args }) => args), [[{
        text: 'Saved', type: 'success', stayTime: 5000, inEffect: { left: '0', opacity: 'show' },
    }]]);
    assert.equal(controls.choose.disabled, false);
});

test('failed uploads retain the old preview and selection and permit retry', async () => {
    await selectImage();
    controls.image.src = '/old-avatar.png';
    mock.method(globalThis, 'fetch', async () => Response.json({ message: 'Too large' }, { status: 400 }));
    await editor.submit('upload');
    assert.equal(controls.image.src, '/old-avatar.png');
    assert.equal(controls['crop-status'].textContent, 'Too large');
    assert.equal(controls.dialog.open, true);
    assert.ok(editor.selectedFile);
    assert.equal(notices.mock.callCount(), 0);
    globalThis.fetch.mock.mockImplementation(async () => Response.json({ url: '/retry.png' }));
    await editor.submit('upload');
    assert.equal(controls.image.src, '/retry.png');
    assert.equal(controls.status.textContent, '');
    assert.equal(controls['crop-status'].textContent, '');
    assert.equal(notices.mock.callCount(), 1);
});

test('non-JSON server errors are visible rather than success-shaped', async () => {
    mock.method(globalThis, 'fetch', async () => new Response('Forbidden', { status: 403 }));
    await editor.submit('remove');
    assert.equal(controls.status.textContent, 'Request failed');
    assert.equal(controls.remove.disabled, false);
    assert.equal(notices.mock.callCount(), 0);
});

test('removal immediately restores the silhouette without submitting file IDs', async () => {
    controls.silhouette.setAttribute('hidden', '');
    mock.method(globalThis, 'fetch', async (url, options) => {
        assert.equal(url, '/remove');
        assert.deepEqual([...options.body.keys()], ['SecurityID']);
        return Response.json({ url: '' });
    });
    await editor.submit('remove');
    assert.equal(controls.image.hidden, true);
    assert.equal(controls.silhouette.hasAttribute('hidden'), false);
    assert.equal(controls.remove.hidden, true);
    assert.equal(controls.status.textContent, '');
    assert.equal(notices.mock.callCount(), 1);
    assert.equal(notices.mock.calls[0].arguments[0].text, 'Removed');
    assert.equal(notices.mock.calls[0].arguments[0].type, 'success');
});

test('invalid file types and oversized files do not open a dialog or upload', async () => {
    for (const file of [new File(['x'], 'image.svg'), new File(['x'.repeat(10000)], 'image.png')]) {
        controls.file.files = [file];
        await editor.selectFile();
        assert.equal(controls.status.textContent, 'Invalid image');
        assert.notEqual(controls.dialog.open, true);
    }
    assert.equal(notices.mock.callCount(), 0);
});

test('missing CMS toast API reports a diagnostic without misreporting a saved avatar', async () => {
    delete window.jQuery.noticeAdd;
    const diagnostic = mock.method(console, 'error', () => {});
    mock.method(globalThis, 'fetch', async () => Response.json({ url: '' }));
    await editor.submit('remove');
    assert.equal(controls.silhouette.hasAttribute('hidden'), false);
    assert.equal(controls.status.textContent, '');
    assert.equal(diagnostic.mock.callCount(), 1);
    assert.match(diagnostic.mock.calls[0].arguments[0], /saved.*notification API is unavailable/);
});

test('toast failures are not presented as upload failures after successful persistence', async () => {
    window.jQuery.noticeAdd = () => { throw new Error('Toast failed'); };
    mock.method(globalThis, 'fetch', async () => Response.json({ url: '' }));
    await assert.rejects(editor.submit('remove'), /Toast failed/);
    assert.equal(controls.status.textContent, '');
    assert.equal(controls.silhouette.hasAttribute('hidden'), false);
    assert.equal(controls.choose.disabled, false);
});

test('per-extension limits and unlimited configurations match the server validator', () => {
    editor.config.limits['.png'] = 5;
    editor.config.limits['.webp'] = null;
    assert.equal(editor.isValidFile(new File(['1234'], 'small.png')), true);
    assert.equal(editor.isValidFile(new File(['12345'], 'limit.png')), false);
    assert.equal(editor.isValidFile(new File(['12345'], 'larger.jpg')), true);
    assert.equal(editor.isValidFile(new File(['x'.repeat(10001)], 'unlimited.webp')), true);
});

test('keyboard panning remains bounded after zooming', async () => {
    await selectImage();
    controls.zoom.value = '4';
    for (let i = 0; i < 500; i += 1) {
        editor.moveWithKeys({ key: 'ArrowRight', preventDefault() {} });
    }
    assert.equal(editor.geometry().left, 0);
    assert.equal(editor.geometry().side, 50);
});

test('concurrent actions are blocked and unmount aborts without applying stale results', async () => {
    let finish;
    let signal;
    const fetch = mock.method(globalThis, 'fetch', (_, options) => {
        signal = options.signal;
        return new Promise((resolve) => { finish = resolve; });
    });
    const request = editor.submit('remove');
    await editor.submit('remove');
    assert.equal(fetch.mock.callCount(), 1);
    assert.equal(controls.choose.disabled, true);
    editor.destroy();
    assert.equal(signal.aborted, true);
    finish(Response.json({ url: '/stale.png' }));
    await request;
    assert.notEqual(controls.image.src, '/stale.png');
    assert.equal(notices.mock.callCount(), 0);
});
