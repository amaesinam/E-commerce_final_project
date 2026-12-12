<?php
$script_path = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$in_admin_dir = strpos($script_path, '/admin/') !== false;
$root_prefix = $in_admin_dir ? '../' : '';
?>
<footer class="site-footer">
    <div class="footer-inner">
        <div class="footer-brand">
            <div class="footer-brand-head">
                <img src="<?php echo $root_prefix; ?>assets/images/School%20Logo.png" alt="Camied Behills International School Logo" class="footer-logo-img" style="height: 48px; width: auto;">
                <div class="footer-logo">CAMIED BEHILLS <span>INTERNATIONAL SCHOOL</span></div>
            </div>
            <p>
                Official school store and online tuition payment portal for Camied Behills International School
                families—providing uniforms, textbooks, stationery, and verified Paystack payments.
            </p>
        </div>

        <div class="footer-col">
            <h4>Quick Links</h4>
            <ul>
                <li><a href="<?php echo $root_prefix; ?>index.php">Home</a></li>
                <li><a href="<?php echo $root_prefix; ?>products.php">Explore Shop</a></li>
                <li><a href="<?php echo $root_prefix; ?>school_fees.php">Pay School Fees</a></li>
                <li><a href="<?php echo $root_prefix; ?>cart.php">Shopping Cart</a></li>
            </ul>
        </div>

        <div class="footer-col">
            <h4>Categories</h4>
            <ul>
                <li><a href="<?php echo $root_prefix; ?>products.php?category=Uniforms">School Uniforms</a></li>
                <li><a href="<?php echo $root_prefix; ?>products.php?category=Books">Books &amp; Textbooks</a></li>
                <li><a href="<?php echo $root_prefix; ?>products.php?category=Stationery">Stationery</a></li>
                <li><a href="<?php echo $root_prefix; ?>products.php?category=Accessories">Accessories</a></li>
            </ul>
        </div>

        <div class="footer-col">
            <h4>School Office</h4>
            <ul class="footer-info-list">
                <li>Mon – Fri: 7:30 AM – 4:00 PM</li>
                <li>Pickup: School Bursar &amp; Store Desk</li>
                <li>Payments: Secured by Paystack (GHS)</li>
                <li><a href="<?php echo $root_prefix; ?>my_account.php">Manage Profile</a></li>
            </ul>
        </div>
    </div>

    <div class="footer-bottom">
        <p>&copy; <?php echo date('Y'); ?> Camied Behills International School. All Rights Reserved.</p>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?php echo $root_prefix; ?>assets/js/script.js?v=20261212b"></script>
<?php if (isset($swal_alert) && is_array($swal_alert) && !empty($swal_alert['text'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof window.showStoreAlert === 'function') {
        window.showStoreAlert(<?php echo json_encode([
            'icon' => $swal_alert['icon'] ?? 'info',
            'title' => $swal_alert['title'] ?? '',
            'text' => $swal_alert['text'] ?? '',
            'redirectUrl' => $swal_alert['redirectUrl'] ?? '',
            'redirectLabel' => $swal_alert['redirectLabel'] ?? '',
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);
    }
});
</script>
<?php endif; ?>
