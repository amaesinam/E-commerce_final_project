<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 * Shared Declaration: MVC Views Layer (app/views/**)
 *
 * AI-assisted sections:
 * - Responsive view templates separated from controller logic, hero video layout, and uniform showcase grid.
 * - Safe output escaping and URL encoding for image filenames with spaces.
 *
 * Independently developed:
 * - Camied Behills International School branding, official school logo, video, and uniform photography.
 * - Page content, category/level organization, and user workflow presentation.
 */

if (!function_exists('escape_home_value')) {
    function escape_home_value($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Camied Behills International School | School Store &amp; Fees Portal</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20261212b">
</head>
<body>

<?php require BASE_PATH . '/includes/header.php'; ?>

<main class="page-content">
    <section class="hero">
        <div class="hero-grid">
            <div class="hero-content">
                <div class="hero-brand-row">
                    <img src="assets/images/School%20Logo.png" alt="Camied Behills International School Logo" style="height: 42px; width: auto;">
                    <span>Camied Behills International School</span>
                </div>
                <h1>Everything Your Child Needs, <span>In One Place.</span></h1>
                <p class="hero-description">
                    Order official Camied Behills International School uniforms, textbooks, classroom stationery, and
                    daily essentials—plus pay termly school fees online with instant Paystack verification.
                </p>

                <div class="hero-buttons">
                    <a href="products.php" class="shop-btn">Explore Products (<?php echo $total_products; ?>)</a>
                    <a href="school_fees.php" class="fee-btn">Pay School Fees</a>
                </div>

                <div class="hero-highlights">
                    <span>Creche to JHS Ready</span>
                    <span>Verified Paystack Checkout</span>
                    <span>Campus Store Pickup</span>
                </div>
            </div>

            <div class="hero-video-card">
                <div class="hero-video-wrap">
                    <video
                        controls
                        autoplay
                        muted
                        loop
                        playsinline
                        preload="metadata"
                        poster="assets/images/Junior%20uniform.png"
                    >
                        <source src="assets/camied_video.mp4" type="video/mp4">
                        Your browser does not support HTML5 video.
                    </video>
                </div>
                <div class="hero-video-caption">
                    <strong>Camied Behills International School</strong>
                    <span>Campus Store, Official Uniforms &amp; Parent Portal</span>
                </div>
            </div>
        </div>
    </section>

    <section class="stats-strip" aria-label="Store highlights">
        <div class="stats-grid">
            <div class="stat-item">
                <strong><?php echo $total_products; ?>+</strong>
                <span>Curated School Essentials</span>
            </div>
            <div class="stat-item">
                <strong>5 Levels</strong>
                <span>Creche, Nursery, KG, Primary &amp; JHS</span>
            </div>
            <div class="stat-item">
                <strong>GH₵ / MoMo</strong>
                <span>Card &amp; Mobile Money via Paystack</span>
            </div>
            <div class="stat-item">
                <strong>100% Tracked</strong>
                <span>Instant Order &amp; Fee History</span>
            </div>
        </div>
    </section>

    <section class="home-section">
        <div class="section-inner">
            <div class="section-header">
                <h2>Shop By Category</h2>
                <p>Click any category below to jump straight to matching school supplies.</p>
            </div>

            <div class="category-container">
                <a href="products.php?category=Uniforms" class="category-card">
                    <div class="category-image">
                        <img src="assets/images/Junior%20uniform.png" alt="Camied Behills Official School Uniforms">
                    </div>
                    <h3>School Uniforms</h3>
                    <p>Official Camied Behills check dresses, knit vests, ties, and Friday wear for every class.</p>
                    <span class="category-link">Browse Uniforms (<?php echo $category_counts['Uniforms']; ?>)</span>
                </a>

                <a href="products.php?category=Books" class="category-card">
                    <div class="category-image">
                        <img src="assets/images/primary_textbooks.jpg" alt="Books and Textbooks">
                    </div>
                    <h3>Books &amp; Textbooks</h3>
                    <p>NaCCA-standard textbooks, early phonics workbooks, and ruled exercise book packs.</p>
                    <span class="category-link">Browse Books (<?php echo $category_counts['Books']; ?>)</span>
                </a>

                <a href="products.php?category=Stationery" class="category-card">
                    <div class="category-image">
                        <img src="assets/images/mathset.jpg" alt="School Stationery">
                    </div>
                    <h3>Stationery</h3>
                    <p>Mathematical sets, jumbo crayons, HB pencils, erasers, rulers, and ballpoint pens.</p>
                    <span class="category-link">Browse Stationery (<?php echo $category_counts['Stationery']; ?>)</span>
                </a>

                <a href="products.php?category=Accessories" class="category-card">
                    <div class="category-image">
                        <img src="assets/images/bag.jpg" alt="School Accessories">
                    </div>
                    <h3>School Accessories</h3>
                    <p>Ergonomic backpacks, leather school shoes, socks, insulated lunch boxes, and bottles.</p>
                    <span class="category-link">Browse Accessories (<?php echo $category_counts['Accessories']; ?>)</span>
                </a>
            </div>
        </div>
    </section>

    <?php if (count($featured_products) > 0): ?>
    <section class="home-section home-section-alt">
        <div class="section-inner">
            <div class="section-header">
                <h2>Popular School Essentials</h2>
                <p>A quick look at parent favourites ready in our campus store right now.</p>
            </div>

            <div class="featured-grid">
                <?php foreach ($featured_products as $item): ?>
                    <article class="product-card">
                        <div class="product-image">
                            <img
                                src="assets/images/<?php echo rawurlencode((string) $item['image']); ?>"
                                alt="<?php echo escape_home_value($item['name']); ?>"
                            >
                        </div>
                        <div class="product-info">
                            <div class="product-meta">
                                <span class="product-category"><?php echo escape_home_value($item['category']); ?></span>
                                <span class="product-level-tag"><?php echo escape_home_value($item['school_level']); ?></span>
                            </div>
                            <h3><?php echo escape_home_value($item['name']); ?></h3>
                            <p class="product-desc"><?php echo escape_home_value($item['description']); ?></p>
                            <h4>GH₵<?php echo number_format((float) $item['price'], 2); ?></h4>
                            <a href="products.php?category=<?php echo urlencode((string) $item['category']); ?>" class="btn btn-primary">
                                View in Shop
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <section class="home-section">
        <div class="section-inner">
            <div class="section-header">
                <h2>Official School Uniform Collection</h2>
                <p>Explore authentic Camied Behills International School uniforms featuring our official colours, check patterns, and school crest.</p>
            </div>

            <div class="uniform-showcase-grid">
                <?php foreach ($uniform_showcase as $u): ?>
                    <a href="products.php?category=Uniforms" class="uniform-card">
                        <div class="uniform-card-img">
                            <img
                                src="assets/images/<?php echo rawurlencode($u['image']); ?>"
                                alt="<?php echo escape_home_value($u['title']); ?>"
                            >
                        </div>
                        <div class="uniform-card-body">
                            <h3><?php echo escape_home_value($u['title']); ?></h3>
                            <p><?php echo escape_home_value($u['subtitle']); ?></p>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="home-section home-section-alt">
        <div class="section-inner">
            <div class="section-header">
                <h2>Shop According to School Level</h2>
                <p>Select your child's stage to filter uniforms, books, and supplies matched to their class.</p>
            </div>

            <div class="levels-container">
                <a href="products.php?level=Creche" class="level-card">
                    <strong>Creche</strong>
                    <span>Soft wear &amp; starter crayons</span>
                </a>
                <a href="products.php?level=Nursery" class="level-card">
                    <strong>Nursery</strong>
                    <span>Phonics books &amp; lunch sets</span>
                </a>
                <a href="products.php?level=Kindergarten" class="level-card">
                    <strong>Kindergarten</strong>
                    <span>Pinafores &amp; writing kits</span>
                </a>
                <a href="products.php?level=Primary" class="level-card">
                    <strong>Primary</strong>
                    <span>Textbooks, PE &amp; backpacks</span>
                </a>
                <a href="products.php?level=JHS" class="level-card">
                    <strong>Junior High (JHS)</strong>
                    <span>Blazers, maths &amp; geometry sets</span>
                </a>
            </div>
        </div>
    </section>

    <section class="home-section">
        <div class="section-inner">
            <div class="section-header">
                <h2>How Our Parent Portal Works</h2>
                <p>Simple, transparent ordering and tuition payments designed for busy parents and guardians.</p>
            </div>

            <div class="steps-grid">
                <div class="step-card">
                    <span class="step-label">Step 1</span>
                    <h3>Pick Supplies or Enter Fees</h3>
                    <p>Add uniforms, books, or stationery to your cart—or enter your child's name, level, and tuition amount on the School Fees page.</p>
                </div>
                <div class="step-card">
                    <span class="step-label">Step 2</span>
                    <h3>Pay Securely via Paystack</h3>
                    <p>Complete payment with Mobile Money or bank card. Every transaction is verified automatically before your record updates.</p>
                </div>
                <div class="step-card">
                    <span class="step-label">Step 3</span>
                    <h3>Track Orders &amp; Pick Up</h3>
                    <p>View verified references anytime under My Orders and Fee History, and collect packaged supplies from the school store desk.</p>
                </div>
            </div>
        </div>
    </section>

    <section class="home-section">
        <div class="section-inner">
            <div class="info-cta-box">
                <div>
                    <h2>Need to Pay Termly School Fees Online?</h2>
                    <p>
                        Skip the queue at the Camied Behills International School bursar's office. Submit your child's
                        details online, receive a Paystack transaction reference, and keep all your payment receipts organized.
                    </p>
                </div>
                <div class="hero-buttons" style="margin-bottom: 0;">
                    <a href="school_fees.php" class="btn btn-gold">Pay School Fees Now</a>
                    <?php if (!isset($_SESSION['customer_id'])): ?>
                        <a href="register.php" class="btn btn-secondary">Create Parent Account</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</main>

<?php require BASE_PATH . '/includes/footer.php'; ?>

</body>
</html>
