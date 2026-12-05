const root = document.documentElement;
root.dataset.theme = localStorage.getItem('carestash-theme') === 'dark' ? 'dark' : 'light';

const page = document.getElementById('preview-page');
const sheet = document.getElementById('preview-sheet');
const frame = document.getElementById('preview-frame');
const zoomControls = document.getElementById('preview-zoom');
const zoomOut = document.getElementById('preview-zoom-out');
const zoomIn = document.getElementById('preview-zoom-in');
const zoomValue = document.getElementById('preview-zoom-value');
const fit = document.getElementById('preview-fit');
const printButton = document.getElementById('preview-print');
const minimumZoom = 50;
const maximumZoom = 200;
let zoom = 100;

function setZoom(nextZoom) {
    zoom = Math.min(maximumZoom, Math.max(minimumZoom, nextZoom));
    sheet.style.width = zoom === 100 ? '' : `${page.clientWidth}px`;
    sheet.style.zoom = zoom === 100 ? '' : `${zoom}%`;
    zoomValue.value = `${zoom}%`;
    zoomIn.disabled = zoom === maximumZoom;
    zoomOut.disabled = zoom === minimumZoom;
    fit.disabled = zoom === 100;
}

zoomIn.addEventListener('click', () => setZoom(zoom + 25));
zoomOut.addEventListener('click', () => setZoom(zoom - 25));
fit.addEventListener('click', () => setZoom(100));
window.addEventListener('resize', () => setZoom(zoom));
setZoom(100);
zoomControls.hidden = false;

if (frame && 'ResizeObserver' in window) {
    const resizeFrame = () => {
        const body = frame.contentDocument?.body;
        if (!body) return;
        const margins = frame.contentWindow.getComputedStyle(body);
        const height = body.scrollHeight + parseFloat(margins.marginTop) + parseFloat(margins.marginBottom);
        frame.style.height = `${Math.ceil(height)}px`;
    };
    const observer = new ResizeObserver(resizeFrame);
    function observeFrame() {
        const body = frame.contentDocument?.body;
        if (body) {
            observer.disconnect();
            observer.observe(body);
            resizeFrame();
        }
    }
    frame.addEventListener('load', observeFrame);
    observeFrame();
}

printButton.addEventListener('click', () => {
    if (frame) {
        frame.contentWindow.print();
    } else {
        window.print();
    }
});
printButton.hidden = false;
