    </main>

    <!-- Footer Resmi Ekosistem Ilmuna (Palet Navy #1D3B5E -> Teal #0D7A87 -> Sky #52B2DC) -->
    <footer class="notes-footer">
        <div class="notes-footer__inner">
            <div class="notes-footer__brand">
                <iconify-icon icon="solar:microphone-3-bold" width="18"></iconify-icon>
                <span><strong>Ilmuna Notes</strong> · Notulensi Suara Otomatis &amp; PDF Resmi Ekosistem Ilmuna</span>
            </div>
            <div class="notes-footer__meta">
                <span>&copy; <?php echo date('Y'); ?> Ekosistem Ilmuna &middot; Notulensi Suara &amp; Tata Kelola Digital</span>
            </div>
        </div>
    </footer>

    <!-- Mobile Bottom Dock Navigation (<= 768px) -->
    <nav class="notes-mobile-dock" aria-label="Navigasi Mobile">
        <button type="button" class="notes-dock-btn is-active" data-dock-tab="notulen">
            <iconify-icon icon="solar:document-text-bold" width="22"></iconify-icon>
            <span>Notulen</span>
        </button>
        <button type="button" class="notes-dock-btn notes-dock-btn--record" id="btnDockRecord">
            <iconify-icon icon="solar:microphone-3-bold" width="24"></iconify-icon>
            <span>Rekam</span>
        </button>
        <button type="button" class="notes-dock-btn" data-dock-tab="antrean">
            <iconify-icon icon="solar:soundwave-bold" width="22"></iconify-icon>
            <span>Antrean AI</span>
        </button>
        <button type="button" class="notes-dock-btn" data-dock-tab="kop">
            <iconify-icon icon="solar:diploma-verified-bold" width="22"></iconify-icon>
            <span>Kop PDF</span>
        </button>
    </nav>
</body>
</html>
