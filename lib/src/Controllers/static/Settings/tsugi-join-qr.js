/**
 * Draw the course join URL as a QR code in #join-qr.
 * Clicking the code opens a large overlay for a projected screen.
 * Depends on qrcode-generator (Kazuhiko Arase, MIT).
 */
function tsugiShowJoinQr(url, pin) {
    var el = document.getElementById('join-qr');
    var overlay = document.getElementById('join-qr-overlay');
    if ( ! el || typeof qrcode !== 'function' || ! url ) {
        return;
    }
    var qr = qrcode(0, 'M');
    qr.addData(url);
    qr.make();

    el.innerHTML = '';
    var button = document.createElement('button');
    button.type = 'button';
    button.id = 'join-qr-open';
    button.setAttribute('aria-haspopup', 'dialog');
    button.setAttribute('aria-controls', 'join-qr-overlay');
    button.title = 'Click to enlarge the QR code';
    button.style.cssText = 'border:0;background:transparent;padding:0;cursor:pointer;';
    button.innerHTML = qr.createImgTag(4, 8);
    var thumb = button.querySelector('img');
    if ( thumb ) {
        thumb.alt = 'QR code for the course join URL. Click to enlarge.';
        thumb.style.imageRendering = 'pixelated';
    }
    var hint = document.createElement('div');
    hint.className = 'help-block';
    hint.textContent = 'Click the QR code to enlarge it for the room.';
    el.appendChild(button);
    el.appendChild(hint);

    if ( ! overlay ) {
        return;
    }
    var large = overlay.querySelector('#join-qr-large');
    var pinEl = overlay.querySelector('#join-qr-pin');
    var urlEl = overlay.querySelector('#join-qr-url');
    if ( large ) {
        large.innerHTML = qr.createImgTag(12, 8);
        var big = large.querySelector('img');
        if ( big ) {
            big.alt = 'Large QR code for the course join URL';
        }
    }
    if ( pinEl ) {
        pinEl.textContent = pin ? String(pin) : '';
    }
    if ( urlEl ) {
        urlEl.textContent = url;
    }

    function openOverlay() {
        overlay.style.display = 'flex';
        overlay.setAttribute('aria-hidden', 'false');
        document.body.classList.add('join-qr-open');
        var closeBtn = overlay.querySelector('#join-qr-close');
        if ( closeBtn ) {
            closeBtn.focus();
        }
    }
    function closeOverlay() {
        overlay.style.display = 'none';
        overlay.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('join-qr-open');
        button.focus();
    }

    button.addEventListener('click', openOverlay);
    overlay.addEventListener('click', function (ev) {
        if ( ev.target === overlay || ev.target.id === 'join-qr-close' ) {
            closeOverlay();
        }
    });
    document.addEventListener('keydown', function (ev) {
        if ( ev.key === 'Escape' && overlay.style.display === 'flex' ) {
            closeOverlay();
        }
    });
}
