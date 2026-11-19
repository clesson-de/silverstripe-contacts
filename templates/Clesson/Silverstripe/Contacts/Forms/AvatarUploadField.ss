<div class="contact-avatar" id="$ID.ATT" data-avatar-config="$ClientConfig.ATT">
    <div class="contact-avatar__portrait">
    <% if $CanChange %>
        <button type="button" class="contact-avatar__choose" aria-label="$EditorLabels.choose.ATT">
    <% else %>
        <div class="contact-avatar__choose contact-avatar__choose--readonly">
    <% end_if %>
        <img class="contact-avatar__image" <% if $PreviewURL %>src="$PreviewURL.ATT"<% else %>hidden<% end_if %> alt="" />
        <svg class="contact-avatar__silhouette" <% if $PreviewURL %>hidden<% end_if %> viewBox="0 0 100 100" aria-hidden="true" focusable="false">
            <circle cx="50" cy="33" r="18" />
            <path d="M14 94v-12a36 36 0 0 1 72 0v12z" />
        </svg>
    <% if $CanChange %>
        </button>
        <input type="file" class="contact-avatar__file no-change-track" accept=".jpg,.jpeg,.png,.webp" hidden />
        <button type="button" class="contact-avatar__remove" aria-label="$EditorLabels.remove.ATT" title="$EditorLabels.remove.ATT" <% if not $PreviewURL %>hidden<% end_if %>>
            <svg viewBox="0 0 16 16" aria-hidden="true" focusable="false">
                <path d="M4 4l8 8M12 4l-8 8" />
            </svg>
        </button>
    <% else %>
        </div>
    <% end_if %>
    </div>
    <p class="contact-avatar__status" role="status" aria-live="polite"></p>
    <% if $CanChange %>
        <dialog class="contact-avatar__dialog" aria-labelledby="{$ID.ATT}_crop_title" aria-describedby="{$ID.ATT}_crop_help">
            <h2 id="{$ID.ATT}_crop_title">$EditorLabels.title.XML</h2>
            <p id="{$ID.ATT}_crop_help">$EditorLabels.instructions.XML</p>
            <div class="contact-avatar__viewport" tabindex="0" role="img" aria-label="$EditorLabels.instructions.ATT">
                <img class="contact-avatar__crop-image" alt="" draggable="false" />
            </div>
            <label for="{$ID.ATT}_zoom">$EditorLabels.zoom.XML</label>
            <input id="{$ID.ATT}_zoom" class="contact-avatar__zoom no-change-track" type="range" min="1" max="4" step="0.01" value="1" />
            <p class="contact-avatar__crop-status" role="status" aria-live="polite"></p>
            <div class="contact-avatar__actions">
                <button type="button" class="contact-avatar__cancel btn btn-secondary">$EditorLabels.cancel.XML</button>
                <button type="button" class="contact-avatar__confirm btn btn-primary">$EditorLabels.confirm.XML</button>
            </div>
        </dialog>
    <% end_if %>
</div>
