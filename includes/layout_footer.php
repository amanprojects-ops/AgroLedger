<?php
/**
 * AgroLedger - Shared Layout Footer
 */

declare(strict_types=1);
?>
        </main>
        <footer class="agro-footer">
            <div>
                <strong><?= e(AGRO_APP_NAME) ?></strong> · <?= e(AGRO_TAGLINE) ?>
            </div>
            <div class="text-muted">
                Theme: Light Professional · Version <span class="fw-semibold text-dark">v<?= e(agro_version()) ?></span>
            </div>
        </footer>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="<?= e(agro_asset_url('assets/js/lib/sweetalert2.all.min.js')) ?>"></script>
<script src="<?= e(agro_asset_url('assets/js/lib/qrcode.min.js')) ?>"></script>
<script src="<?= e(agro_asset_url('assets/js/app.js')) ?>"></script>
</body>
</html>
