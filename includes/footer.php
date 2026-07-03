<?php
/**
 * SmartAttend - Layout Footer template
 * Renders copyright notes, closes body and html wrappers, and integrates local script assets.
 */
include_once __DIR__ . '/auth.php';
$baseUrl = get_base_url();
?>
</div> <!-- Close main-wrapper container -->

<footer class="footer mt-auto py-3 bg-white border-top no-print">
    <div class="container text-center">
        <span class="text-muted font-monospace" style="font-size: 0.85rem;">
            SmartAttend &copy; 2026. All Rights Reserved.
        </span>
    </div>
</footer>

<!-- Scripts -->
<script src="<?php echo $baseUrl; ?>/assets/js/bootstrap.bundle.min.js"></script>
<script src="<?php echo $baseUrl; ?>/assets/js/app.js"></script>

</body>
</html>
