(function() {

    if (window.matchMedia('(pointer: coarse)').matches) return;

    const spotlight = document.createElement('div');
    spotlight.className = 'cursor-lumen-spotlight';
    spotlight.setAttribute('aria-hidden', 'true');
    document.body.appendChild(spotlight);

    let mouseX = window.innerWidth / 2;
    let mouseY = window.innerHeight / 2;
    let currentX = mouseX;
    let currentY = mouseY;
    let isVisible = false;
    let rafId = null;

    function startLoop() {
        if (rafId === null) {
            rafId = requestAnimationFrame(animate);
        }
    }

    window.addEventListener('mousemove', (e) => {
        mouseX = e.clientX;
        mouseY = e.clientY;
        if (!isVisible) {
            spotlight.style.opacity = '1';
            isVisible = true;
        }
        startLoop();
    }, { passive: true });

    window.addEventListener('mouseleave', () => {
        spotlight.style.opacity = '0';
        isVisible = false;
    });

    function animate() {
        const dx = mouseX - currentX;
        const dy = mouseY - currentY;

        if (Math.abs(dx) < 0.35 && Math.abs(dy) < 0.35) {
            currentX = mouseX;
            currentY = mouseY;
            spotlight.style.transform = `translate3d(${currentX}px, ${currentY}px, 0) translate(-50%, -50%)`;
            rafId = null;
            return;
        }

        currentX += dx * 0.16;
        currentY += dy * 0.16;
        spotlight.style.transform = `translate3d(${currentX}px, ${currentY}px, 0) translate(-50%, -50%)`;
        rafId = requestAnimationFrame(animate);
    }
})();

