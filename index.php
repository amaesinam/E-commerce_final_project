<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - Responsive hero video layout, uniform collection showcase grid, and dynamic category count queries.
 * - Safe URL encoding (rawurlencode) for image paths containing spaces.
 *
 * Independently developed:
 * - Camied Behills International School identity, promotional video, official logo, and uniform photography.
 * - Homepage content sections, school-level structure, and store workflow copy.
 */
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/config/database.php';

$category_counts = [
    'Uniforms' => 0,
    'Books' => 0,
    'Stationery' => 0,
    'Accessories' => 0,
];
$total_products = 0;
$featured_products = [];

$count_res = $conn->query("SELECT category, COUNT(*) AS total FROM products GROUP BY category");
if ($count_res) {
    while ($row = $count_res->fetch_assoc()) {
        $cat = (string) ($row['category'] ?? '');
        $cnt = (int) ($row['total'] ?? 0);
        if (array_key_exists($cat, $category_counts)) {
            $category_counts[$cat] = $cnt;
        }
        $total_products += $cnt;
    }
}

$featured_res = $conn->query(
    "SELECT id, name, description, category, school_level, price, image
     FROM products
     ORDER BY id DESC"
);
if ($featured_res) {
    while ($row = $featured_res->fetch_assoc()) {
        $img_name = (string) ($row['image'] ?? '');
        if ($img_name !== '' && is_file(__DIR__ . '/assets/images/' . basename($img_name))) {
            $featured_products[] = $row;
            if (count($featured_products) >= 4) {
                break;
            }
        }
    }
}

$uniform_showcase = [
    [
        'image' => 'Junior uniform.png',
        'title' => 'Junior Girls Blue Check Dress',
        'subtitle' => 'Diamond-check pattern with official Camied Behills crest',
    ],
    [
        'image' => 'check  junior wear male.png',
        'title' => 'Junior Boys Check Wear',
        'subtitle' => 'White collared shirt, navy tie, crest pocket & check shorts',
    ],
    [
        'image' => 'Male Friday wear.webp',
        'title' => 'Boys Yellow Friday Wear',
        'subtitle' => 'Gold V-neck polo with school crest & tailored navy shorts',
    ],
    [
        'image' => 'uniform_1_girl_check_skirt.png',
        'title' => 'Girls Check Skirt Uniform',
        'subtitle' => 'Crisp white shirt, navy tie & pleated check skirt',
    ],
    [
        'image' => 'uniform_2_girl_navy_pleated_skirt.png',
        'title' => 'Girls Navy Vest & Skirt',
        'subtitle' => 'Gold-trimmed navy knit vest with crest & pleated skirt',
    ],
    [
        'image' => 'uniform_3_girl_yellow_top_navy_skirt.png',
        'title' => 'Girls Friday Wear & Skirt',
        'subtitle' => 'Yellow V-neck Friday top with crest & navy skirt',
    ],
    [
        'image' => 'uniform_5_boy_vest_shorts.png',
        'title' => 'Boys Navy Vest & Shorts',
        'subtitle' => 'Gold-trimmed navy vest with crest, white shirt & shorts',
    ],
];

function escape_home_value($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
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

<?php require __DIR__ . '/includes/header.php'; ?>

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

<?php require __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
