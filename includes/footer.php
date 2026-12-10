<?php
/**
 * KPI Manager — Page layout (bottom)
 * Developed by Ing. DJOUAKEP DIEKEP Junior — © 2026 Junior DJOUAKEP DIEKEP. All rights reserved.
 */
?>
    </main>
    <footer class="app-footer">
      <span><?= e(setting('company_name', '')) ?> · <?= e(APP_NAME) ?> v<?= APP_VERSION ?></span>
      <span>© <?= date('Y') ?> — <?= t('Développé par', 'Developed by') ?> <a href="<?= APP_AUTHOR_CONTACT ?>" target="_blank" rel="noopener"><?= e(APP_AUTHOR) ?></a></span>
    </footer>
  </div>
</div>
<script src="<?= url('assets/vendor/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= url('assets/js/app.js') ?>"></script>
<?php if (!empty($extraScripts)) echo $extraScripts; ?>
</body>
</html>
