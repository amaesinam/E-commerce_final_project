<?php

require_once __DIR__ . '/BaseController.php';
require_once BASE_PATH . '/app/models/ProductModel.php';

class HomeController extends BaseController
{
    public function index()
    {
        $productModel = new ProductModel($this->conn);
        $summary = $productModel->getCategoryCounts();
        $featured = $productModel->getFeaturedWithExistingImages(BASE_PATH . '/assets/images', 4);

        $uniformShowcase = [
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

        $this->render('home/index', [
            'category_counts' => $summary['categories'],
            'total_products' => $summary['total'],
            'featured_products' => $featured,
            'uniform_showcase' => $uniformShowcase,
        ]);
    }
}
