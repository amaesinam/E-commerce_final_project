SET FOREIGN_KEY_CHECKS = 0;

-- Remove the old e-commerce tables
DROP TABLE IF EXISTS `cart`;
DROP TABLE IF EXISTS `orderdetails`;
DROP TABLE IF EXISTS `payment`;
DROP TABLE IF EXISTS `orders`;
DROP TABLE IF EXISTS `products`;
DROP TABLE IF EXISTS `customer`;
DROP TABLE IF EXISTS `brands`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `tasks`;

-- Remove any existing Advance School tables
DROP TABLE IF EXISTS `order_items`;
DROP TABLE IF EXISTS `school_fee_payments`;
DROP TABLE IF EXISTS `customers`;

SET FOREIGN_KEY_CHECKS = 1;


-- 1. CUSTOMERS TABLE
CREATE TABLE `customers` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `full_name` VARCHAR(150) NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `phone` VARCHAR(20) DEFAULT NULL,
    `password` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `role` VARCHAR(20) NOT NULL DEFAULT 'customer',

    PRIMARY KEY (`id`),
    UNIQUE KEY `email` (`email`)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;


-- 2. PRODUCTS TABLE
CREATE TABLE `products` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(150) NOT NULL,
    `description` TEXT DEFAULT NULL,
    `category` VARCHAR(100) DEFAULT NULL,
    `school_level` VARCHAR(50) DEFAULT NULL,
    `price` DECIMAL(10,2) NOT NULL,
    `image` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;


-- 3. ORDERS TABLE
CREATE TABLE `orders` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `customer_id` INT(11) NOT NULL,
    `total_amount` DECIMAL(10,2) NOT NULL,
    `status` VARCHAR(50) DEFAULT 'Pending',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `payment_status` VARCHAR(50) DEFAULT NULL,
    `paystack_reference` VARCHAR(100) DEFAULT NULL,
    `payment_channel` VARCHAR(50) DEFAULT NULL,
    `paid_at` DATETIME DEFAULT NULL,
    `paystack_authorization_url` TEXT DEFAULT NULL,

    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_orders_paystack_reference` (`paystack_reference`),
    KEY `customer_id` (`customer_id`),

    CONSTRAINT `orders_ibfk_1`
        FOREIGN KEY (`customer_id`)
        REFERENCES `customers` (`id`)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;


-- 4. ORDER ITEMS TABLE
CREATE TABLE `order_items` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `order_id` INT(11) NOT NULL,
    `product_id` INT(11) NOT NULL,
    `quantity` INT(11) NOT NULL,
    `price` DECIMAL(10,2) NOT NULL,

    PRIMARY KEY (`id`),
    KEY `order_id` (`order_id`),
    KEY `product_id` (`product_id`),

    CONSTRAINT `order_items_ibfk_1`
        FOREIGN KEY (`order_id`)
        REFERENCES `orders` (`id`),

    CONSTRAINT `order_items_ibfk_2`
        FOREIGN KEY (`product_id`)
        REFERENCES `products` (`id`)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;


-- 5. SCHOOL FEE PAYMENTS TABLE
CREATE TABLE `school_fee_payments` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `customer_id` INT(11) NOT NULL,
    `student_name` VARCHAR(150) NOT NULL,
    `school_level` VARCHAR(50) DEFAULT NULL,
    `amount` DECIMAL(10,2) NOT NULL,
    `payment_status` VARCHAR(50) DEFAULT 'Pending',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `paystack_reference` VARCHAR(100) DEFAULT NULL,
    `payment_channel` VARCHAR(50) DEFAULT NULL,
    `paid_at` DATETIME DEFAULT NULL,

    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_school_fee_payments_paystack_reference`
        (`paystack_reference`),
    KEY `customer_id` (`customer_id`),

    CONSTRAINT `school_fee_payments_ibfk_1`
        FOREIGN KEY (`customer_id`)
        REFERENCES `customers` (`id`)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

-- Default administrator and sample parent accounts
INSERT INTO `customers` (`id`, `full_name`, `email`, `phone`, `password`, `role`)
VALUES
    (1, 'School Administrator', 'admin@advance.edu.gh', '0000000000', '$2y$10$FpOTpW2j1ID17t4Mq8Goieb25iZwHZt9Qgh8ejTj0T.Vc6ijEZWb.', 'admin'),
    (2, 'Ama Mensah', 'ama.mensah@example.com', '0244123456', '$2y$10$FpOTpW2j1ID17t4Mq8Goieb25iZwHZt9Qgh8ejTj0T.Vc6ijEZWb.', 'customer'),
    (3, 'Kwabena Boateng', 'kwabena.boateng@example.com', '0208112233', '$2y$10$FpOTpW2j1ID17t4Mq8Goieb25iZwHZt9Qgh8ejTj0T.Vc6ijEZWb.', 'customer'),
    (4, 'Abena Osei', 'abena.osei@example.com', '0553445566', '$2y$10$FpOTpW2j1ID17t4Mq8Goieb25iZwHZt9Qgh8ejTj0T.Vc6ijEZWb.', 'customer'),
    (5, 'Kofi Adjei', 'kofi.adjei@example.com', '0277665544', '$2y$10$FpOTpW2j1ID17t4Mq8Goieb25iZwHZt9Qgh8ejTj0T.Vc6ijEZWb.', 'customer'),
    (6, 'Efua Tetteh', 'efua.tetteh@example.com', '0249887766', '$2y$10$FpOTpW2j1ID17t4Mq8Goieb25iZwHZt9Qgh8ejTj0T.Vc6ijEZWb.', 'customer');

-- Sample school store products across all categories and levels
INSERT INTO `products` (`id`, `name`, `description`, `category`, `school_level`, `price`, `image`)
VALUES
    (1, 'Complete School Blazer Uniform Set', 'Tailored navy blazer, white collared shirt, tie, and pleated skirt or trousers for Junior High School students.', 'Uniforms', 'JHS', 240.00, 'uniform.jpg'),
    (2, 'Creche Polo & Shorts Uniform Set', 'Soft breathable navy cotton polo shirt with gold collar trim paired with comfortable elastic-waist shorts.', 'Uniforms', 'Creche', 95.00, 'creche_uniform.jpg'),
    (3, 'Kindergarten Pinafore & Shirt Uniform', 'Crisp white short-sleeve collared blouse with a navy and burgundy plaid pleated pinafore dress.', 'Uniforms', 'Kindergarten', 125.00, 'kg_uniform.jpg'),
    (4, 'Primary PE Sportswear Tracksuit Set', 'Navy and gold athletic physical education jersey paired with matching breathable track pants.', 'Uniforms', 'Primary', 140.00, 'pe_uniform.jpg'),
    (5, 'Mathematics Textbook (Basics 7, 8 & 9)', 'NaCCA standard-based curriculum JHS mathematics textbook with worked examples and practice tests.', 'Books', 'JHS', 75.00, 'maths.jpg'),
    (6, 'Colourful Exercise Books (Pack of 10)', 'Ruled A4 80-page durable exercise books in assorted bright covers for daily classwork.', 'Books', 'Primary', 45.00, 'books.jpg'),
    (7, 'Nursery ABC Phonics & Numbers Workbooks', 'Two brightly illustrated early learning workbooks covering phonics, letters, and counting 1 to 20.', 'Books', 'Nursery', 35.00, 'nursery_workbook.jpg'),
    (8, 'Primary Science & English Reader Set', 'Two-book primary curriculum bundle featuring Primary Integrated Science and English Comprehension.', 'Books', 'Primary', 90.00, 'primary_textbooks.jpg'),
    (9, 'Helix Oxford Mathematical Instrument Set', 'Complete tin geometry set with compass, divider, protractor, set squares, ruler, pencil, and eraser.', 'Stationery', 'JHS', 25.00, 'mathset.jpg'),
    (10, 'Jumbo Crayons & Washable Markers Pack', 'Non-toxic jumbo wax crayons and washable felt markers designed for little hands in Creche.', 'Stationery', 'Creche', 30.00, 'crayons_markers.jpg'),
    (11, 'HB Pencils, Erasers & Sharpener Kit', 'Starter writing pack with five sharpened HB pencils, two clean erasers, and a metal sharpener.', 'Stationery', 'Kindergarten', 20.00, 'pencil_kit.jpg'),
    (12, 'Student Pens, Highlighters & Ruler Set', 'Blue and black ballpoint pens, two pastel highlighters, and a shatter-resistant 30cm clear ruler.', 'Stationery', 'JHS', 28.00, 'pen_ruler_set.jpg'),
    (13, 'Ergonomic Navy & Teal School Backpack', 'Spacious multi-compartment backpack with padded shoulder straps, side bottle pockets, and reflective trim.', 'Accessories', 'Primary', 165.00, 'bag.jpg'),
    (14, 'Striped White & Navy School Socks (3 Pairs)', 'Soft cotton-rich crew school socks with navy and burgundy cuff stripes and reinforced heels.', 'Accessories', 'Primary', 32.00, 'socks.jpg'),
    (15, 'Insulated Lunch Box & Steel Water Bottle', 'Leak-proof insulated lunch bag paired with a matching stainless steel flip-straw school water bottle.', 'Accessories', 'Nursery', 85.00, 'lunch_bottle_set.jpg'),
    (16, 'Classic Black Leather School Shoes', 'Polished black genuine-look leather lace-up school shoes with cushioned collar and sturdy grip sole.', 'Accessories', 'JHS', 180.00, 'school_shoes.jpg');

-- Sample orders
INSERT INTO `orders` (`id`, `customer_id`, `total_amount`, `status`, `payment_status`, `paystack_reference`, `payment_channel`, `paid_at`)
VALUES
    (1, 2, 210.00, 'Pending', 'Pending', 'SHOP-SAMPLE-001', NULL, NULL),
    (2, 3, 420.00, 'Completed', 'Successful', 'SHOP-SAMPLE-PAID-002', 'card', DATE_SUB(NOW(), INTERVAL 2 DAY)),
    (3, 4, 204.00, 'Processing', 'Successful', 'SHOP-SAMPLE-PAID-003', 'mobile_money', DATE_SUB(NOW(), INTERVAL 1 DAY)),
    (4, 5, 100.00, 'Pending', 'Failed', 'SHOP-SAMPLE-FAIL-004', NULL, NULL),
    (5, 6, 125.00, 'Cancelled', 'Failed', 'SHOP-SAMPLE-CANC-005', NULL, NULL);

-- Sample order items
INSERT INTO `order_items` (`order_id`, `product_id`, `quantity`, `price`)
VALUES
    (1, 13, 1, 165.00),
    (1, 6, 1, 45.00),
    (2, 1, 1, 240.00),
    (2, 16, 1, 180.00),
    (3, 4, 1, 140.00),
    (3, 14, 2, 32.00),
    (4, 5, 1, 75.00),
    (4, 9, 1, 25.00),
    (5, 2, 1, 95.00),
    (5, 10, 1, 30.00);

-- Sample school fee payments
INSERT INTO `school_fee_payments` (`customer_id`, `student_name`, `school_level`, `amount`, `payment_status`, `paystack_reference`, `payment_channel`, `paid_at`)
VALUES
    (2, 'Kwame Mensah', 'Primary', 850.00, 'Pending', 'SFS-SAMPLE-PEND-001', NULL, NULL),
    (3, 'Akua Boateng', 'JHS', 1200.00, 'Successful', 'SFS-SAMPLE-PAID-002', 'mobile_money', DATE_SUB(NOW(), INTERVAL 3 DAY)),
    (4, 'Yaw Osei', 'Kindergarten', 650.00, 'Successful', 'SFS-SAMPLE-PAID-003', 'card', DATE_SUB(NOW(), INTERVAL 1 DAY)),
    (5, 'Nana Adjei', 'Creche', 550.00, 'Pending', 'SFS-SAMPLE-PEND-004', NULL, NULL),
    (6, 'Esi Tetteh', 'Nursery', 600.00, 'Failed', 'SFS-SAMPLE-FAIL-005', NULL, NULL);