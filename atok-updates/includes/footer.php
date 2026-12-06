<!-- Shared office contact details appear below each page. -->
</main>
<?php $inModal = ($_GET['modal'] ?? '') === '1'; ?>
<?php if (!$inModal): ?>
<footer class="site-footer">
    <div class="container footer-grid">
        <div>
            <p class="footer-kicker">Municipality of Atok · Benguet</p>
            <p class="mb-0">Atok MDRRM System</p>
        </div>
        <section aria-labelledby="footer-contact-heading">
            <h2 id="footer-contact-heading">Contact Atok MDRRMO</h2>
            <ul class="footer-contact-list">
                <li><a href="tel:+639218717244">0921 871 7244</a></li>
                <li><a href="mailto:drrm2612@gmail.com">drrm2612@gmail.com</a></li>
                <li><a href="https://www.facebook.com/MDRRMAtok" target="_blank" rel="noopener noreferrer">Facebook page</a></li>
            </ul>
        </section>
    </div>
</footer>
<?php endif; ?>
<?php $base = h(rtrim($baseUrl, '/')); ?>
<script>
    // The same menu links are used on phones and desktops.
    const menuButton = document.getElementById('menu-button');
    if (menuButton) {
        menuButton.addEventListener('click', function () {
            const menu = document.getElementById('menu');
            const open = menu.classList.toggle('menu-open');
            menuButton.setAttribute('aria-expanded', String(open));
        });
    }
</script>
<script src="<?= $base ?>/assets/js/password-toggle.js?v=3" defer></script>
<script src="<?= $base ?>/assets/js/confirm.js?v=2" defer></script>
<script src="<?= $base ?>/assets/js/enhance.js?v=1" defer></script>
</body>
</html>
