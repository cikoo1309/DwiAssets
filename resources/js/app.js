document.querySelectorAll('[data-qr-scanner]').forEach((scannerElement) => {
    const textarea = document.getElementById(scannerElement.dataset.qrInput);
    const reader = scannerElement.querySelector('[data-qr-reader]');
    const startButton = scannerElement.querySelector('[data-qr-start]');
    const stopButton = scannerElement.querySelector('[data-qr-stop]');
    const status = scannerElement.querySelector('[data-qr-status]');
    let scanner;

    startButton.addEventListener('click', async () => {
        startButton.disabled = true;
        status.textContent = 'Meminta akses kamera...';

        try {
            if (!scanner) {
                const { Html5Qrcode } = await import('html5-qrcode');
                scanner = new Html5Qrcode(reader.id, false);
            }

            await scanner.start(
                { facingMode: 'environment' },
                { fps: 10, qrbox: { width: 250, height: 250 } },
                (decodedText) => {
                    const token = decodedText.trim();

                    if (token === '') {
                        return;
                    }

                    const existingTokens = new Set(
                        textarea.value
                            .split(/[\s,]+/)
                            .filter(Boolean)
                            .map((existingToken) => existingToken.toLowerCase()),
                    );

                    if (existingTokens.has(token.toLowerCase())) {
                        status.textContent = 'QR ini sudah ada di daftar.';

                        return;
                    }

                    textarea.value = textarea.value.trim() === ''
                        ? token
                        : `${textarea.value.trim()}\n${token}`;
                    textarea.dispatchEvent(new Event('input', { bubbles: true }));
                    status.textContent = 'QR ditambahkan. Arahkan kamera ke unit berikutnya.';
                },
                () => {},
            );

            startButton.hidden = true;
            stopButton.hidden = false;
            stopButton.disabled = false;
            status.textContent = 'Kamera aktif. Arahkan QR unit ke bingkai.';
        } catch (error) {
            startButton.disabled = false;
            status.textContent = `Kamera tidak dapat dimulai: ${error instanceof Error ? error.message : String(error)}. Token tetap dapat dimasukkan secara manual.`;
        }
    });

    stopButton.addEventListener('click', async () => {
        stopButton.disabled = true;

        try {
            await scanner.stop();
            stopButton.hidden = true;
            startButton.hidden = false;
            startButton.disabled = false;
            status.textContent = 'Kamera dihentikan. Token tetap dapat dimasukkan secara manual.';
        } catch (error) {
            stopButton.disabled = false;
            status.textContent = `Kamera tidak dapat dihentikan dengan benar: ${error instanceof Error ? error.message : String(error)}.`;
        }
    });
});
