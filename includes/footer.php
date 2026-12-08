<!-- Shared office contact details appear below each page. -->
            </main>
<?php $inModal = ($_GET['modal'] ?? '') === '1'; ?>
<?php if (!$inModal): ?>
            <footer class="site-footer" id="contact" tabindex="-1">
                <p class="footer-kicker">Municipality of Atok · Benguet</p>
                <p class="footer-office">Atok Municipal Disaster Risk Reduction and Management Office</p>
                <ul class="footer-contact-row" aria-label="Contact the office">
                    <li><a href="tel:+639218717244">0921 871 7244</a></li>
                    <li><a href="mailto:drrm2612@gmail.com">drrm2612@gmail.com</a></li>
                    <li><a href="https://www.facebook.com/MDRRMAtok" target="_blank" rel="noopener noreferrer">Facebook page</a></li>
                </ul>
            </footer>
        </div>
<?php endif; ?>
<?php $base = h(rtrim($baseUrl, '/')); ?>
<script src="<?= $base ?>/assets/js/password-toggle.js?v=3" defer></script>
<script src="<?= $base ?>/assets/js/confirm.js?v=2" defer></script>
<script src="<?= $base ?>/assets/js/nav.js?v=2" defer></script>
<script src="<?= $base ?>/assets/js/enhance.js?v=1" defer></script>
</body>
</html>
