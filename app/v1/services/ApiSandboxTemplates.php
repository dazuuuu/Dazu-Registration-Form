<?php
// app/v1/services/ApiSandboxTemplates.php — the 5 domain templates for the self-service API Sandbox
// Generator. Pure data: each template lists its resources (fields + an optional upload_field + how many
// rows to seed + a closure that builds one fake row). ApiSandboxService.php is the one engine that serves
// every template the same way — nothing here writes to the database or renders HTML.
if (!function_exists('apisbx_templates')) {

    function apisbx_rand_pick(array $a)
    {
        return $a[array_rand($a)];
    }

    /** One template per "resource" key: label, fields (for docs), optional upload_field, seed_count, seed(). */
    function apisbx_templates(): array
    {
        return [
            'ecommerce' => [
                'label' => 'Ecommerce', 'icon' => 'fa-cart-shopping',
                'description' => 'A small online shop: products with stock, orders customers place, and payments against those orders.',
                'roles' => ['admin', 'staff', 'customer'],
                'resources' => [
                    'products' => [
                        'label' => 'Products', 'upload_field' => 'image', 'seed_count' => 24,
                        'fields' => ['name' => 'string', 'sku' => 'string', 'category' => 'string', 'price' => 'decimal', 'stock' => 'integer', 'image' => 'string (url, optional)'],
                        'seed' => fn(int $i, array $s) => ['name' => apisbx_rand_pick(['Classic', 'Pro', 'Lite', 'Max', 'Studio']) . ' Item ' . $i, 'sku' => 'SKU-' . str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'category' => apisbx_rand_pick(['Electronics', 'Clothing', 'Home', 'Beauty']), 'price' => random_int(500, 15000) / 100, 'stock' => random_int(0, 200), 'image' => null],
                    ],
                    'orders' => [
                        'label' => 'Orders', 'seed_count' => 18,
                        'fields' => ['product_id' => 'integer', 'customer_id' => 'integer', 'quantity' => 'integer', 'status' => 'string (pending|shipped|delivered|cancelled)', 'total' => 'decimal'],
                        'seed' => function (int $i, array $s) {
                            $qty = random_int(1, 4);
                            return ['product_id' => apisbx_rand_pick($s['products'] ?: [1]), 'customer_id' => random_int(1, 50), 'quantity' => $qty, 'status' => apisbx_rand_pick(['pending', 'shipped', 'delivered', 'cancelled']), 'total' => round($qty * random_int(500, 15000) / 100, 2)];
                        },
                    ],
                    'payments' => [
                        'label' => 'Payments', 'seed_count' => 14,
                        'fields' => ['order_id' => 'integer', 'amount' => 'decimal', 'method' => 'string (mpesa|card|cash)', 'status' => 'string (pending|confirmed|failed)'],
                        'seed' => fn(int $i, array $s) => ['order_id' => apisbx_rand_pick($s['orders'] ?: [1]), 'amount' => random_int(500, 15000) / 100, 'method' => apisbx_rand_pick(['mpesa', 'card', 'cash']), 'status' => apisbx_rand_pick(['pending', 'confirmed', 'failed'])],
                    ],
                ],
            ],
            'realestate' => [
                'label' => 'Real Estate', 'icon' => 'fa-building',
                'description' => 'Property listings, buyer/tenant inquiries, and scheduled viewings.',
                'roles' => ['admin', 'agent', 'client'],
                'resources' => [
                    'properties' => [
                        'label' => 'Properties', 'upload_field' => 'image', 'seed_count' => 20,
                        'fields' => ['title' => 'string', 'type' => 'string (apartment|house|land|office)', 'location' => 'string', 'price' => 'decimal', 'bedrooms' => 'integer', 'bathrooms' => 'integer', 'status' => 'string (available|under_offer|sold)', 'image' => 'string (url, optional)'],
                        'seed' => fn(int $i, array $s) => ['title' => apisbx_rand_pick(['Garden', 'Riverside', 'Hilltop', 'Lakeview', 'City']) . ' ' . apisbx_rand_pick(['Apartment', 'House', 'Plot', 'Office']) . ' ' . $i, 'type' => apisbx_rand_pick(['apartment', 'house', 'land', 'office']), 'location' => apisbx_rand_pick(['Nairobi', 'Mombasa', 'Kisumu', 'Nakuru', 'Eldoret']), 'price' => random_int(500000, 25000000), 'bedrooms' => random_int(0, 6), 'bathrooms' => random_int(1, 4), 'status' => apisbx_rand_pick(['available', 'under_offer', 'sold']), 'image' => null],
                    ],
                    'inquiries' => [
                        'label' => 'Inquiries', 'seed_count' => 12,
                        'fields' => ['property_id' => 'integer', 'customer_id' => 'integer', 'message' => 'string', 'status' => 'string (new|responded|closed)'],
                        'seed' => fn(int $i, array $s) => ['property_id' => apisbx_rand_pick($s['properties'] ?: [1]), 'customer_id' => random_int(1, 50), 'message' => 'Is this still available? I would like to view it.', 'status' => apisbx_rand_pick(['new', 'responded', 'closed'])],
                    ],
                    'viewings' => [
                        'label' => 'Viewings', 'seed_count' => 10,
                        'fields' => ['property_id' => 'integer', 'customer_id' => 'integer', 'scheduled_at' => 'datetime', 'status' => 'string (scheduled|done|cancelled)'],
                        'seed' => fn(int $i, array $s) => ['property_id' => apisbx_rand_pick($s['properties'] ?: [1]), 'customer_id' => random_int(1, 50), 'scheduled_at' => gmdate('Y-m-d H:i:s', time() + random_int(-5, 10) * 86400), 'status' => apisbx_rand_pick(['scheduled', 'done', 'cancelled'])],
                    ],
                ],
            ],
            'hotel' => [
                'label' => 'Hotel / Restaurant', 'icon' => 'fa-utensils',
                'description' => 'Rooms to book, a small menu, and orders that move through a kitchen (pending → preparing → ready → served).',
                'roles' => ['admin', 'staff', 'guest'],
                'resources' => [
                    'rooms' => [
                        'label' => 'Rooms', 'upload_field' => 'image', 'seed_count' => 16,
                        'fields' => ['number' => 'string', 'type' => 'string (single|double|suite)', 'price' => 'decimal', 'capacity' => 'integer', 'status' => 'string (available|occupied|cleaning)', 'image' => 'string (url, optional)'],
                        'seed' => fn(int $i, array $s) => ['number' => (100 + $i), 'type' => apisbx_rand_pick(['single', 'double', 'suite']), 'price' => random_int(2000, 25000), 'capacity' => apisbx_rand_pick([1, 2, 4]), 'status' => apisbx_rand_pick(['available', 'occupied', 'cleaning']), 'image' => null],
                    ],
                    'menu_items' => [
                        'label' => 'Menu Items', 'upload_field' => 'image', 'seed_count' => 20,
                        'fields' => ['name' => 'string', 'category' => 'string (starter|main|dessert|drink)', 'price' => 'decimal', 'available' => 'boolean', 'image' => 'string (url, optional)'],
                        'seed' => fn(int $i, array $s) => ['name' => apisbx_rand_pick(['Grilled', 'Fried', 'Steamed', 'Roasted']) . ' Dish ' . $i, 'category' => apisbx_rand_pick(['starter', 'main', 'dessert', 'drink']), 'price' => random_int(150, 2500), 'available' => random_int(0, 9) > 0, 'image' => null],
                    ],
                    'orders' => [
                        'label' => 'Kitchen Orders', 'seed_count' => 14,
                        'fields' => ['table_no' => 'integer', 'customer_id' => 'integer', 'items' => 'string (summary)', 'status' => 'string (pending|preparing|ready|served)', 'total' => 'decimal'],
                        'seed' => fn(int $i, array $s) => ['table_no' => random_int(1, 20), 'customer_id' => random_int(1, 50), 'items' => random_int(1, 3) . ' item(s)', 'status' => apisbx_rand_pick(['pending', 'preparing', 'ready', 'served']), 'total' => random_int(300, 4000)],
                    ],
                ],
            ],
            'lms' => [
                'label' => 'Learning Management (LMS)', 'icon' => 'fa-graduation-cap',
                'description' => 'Courses made of lessons, with students enrolling and tracking progress.',
                'roles' => ['admin', 'tutor', 'student'],
                'resources' => [
                    'courses' => [
                        'label' => 'Courses', 'upload_field' => 'image', 'seed_count' => 10,
                        'fields' => ['title' => 'string', 'description' => 'string', 'price' => 'decimal', 'image' => 'string (url, optional)'],
                        'seed' => fn(int $i, array $s) => ['title' => apisbx_rand_pick(['Intro to', 'Advanced', 'Practical']) . ' Topic ' . $i, 'description' => 'A short course covering the basics and some practice.', 'price' => random_int(0, 5000), 'image' => null],
                    ],
                    'lessons' => [
                        'label' => 'Lessons', 'seed_count' => 30,
                        'fields' => ['course_id' => 'integer', 'title' => 'string', 'content' => 'string', 'order' => 'integer'],
                        'seed' => fn(int $i, array $s) => ['course_id' => apisbx_rand_pick($s['courses'] ?: [1]), 'title' => 'Lesson ' . $i, 'content' => 'Lesson content goes here.', 'order' => $i],
                    ],
                    'enrollments' => [
                        'label' => 'Enrollments', 'seed_count' => 16,
                        'fields' => ['course_id' => 'integer', 'student_id' => 'integer', 'progress' => 'integer (0-100)', 'status' => 'string (active|completed)'],
                        'seed' => fn(int $i, array $s) => ['course_id' => apisbx_rand_pick($s['courses'] ?: [1]), 'student_id' => random_int(1, 50), 'progress' => random_int(0, 100), 'status' => apisbx_rand_pick(['active', 'completed'])],
                    ],
                ],
            ],
            'hospital' => [
                'label' => 'Hospital Management', 'icon' => 'fa-hospital',
                'description' => 'Doctors, patients, appointments between them, and prescriptions written after a visit.',
                'roles' => ['admin', 'doctor', 'staff', 'patient'],
                'resources' => [
                    'doctors' => [
                        'label' => 'Doctors', 'upload_field' => 'photo', 'seed_count' => 10,
                        'fields' => ['name' => 'string', 'specialty' => 'string', 'photo' => 'string (url, optional)'],
                        'seed' => fn(int $i, array $s) => ['name' => 'Dr. ' . apisbx_rand_pick(['James', 'Mary', 'Brian', 'Faith', 'Kevin', 'Grace', 'Peter', 'Ann']), 'specialty' => apisbx_rand_pick(['General', 'Pediatrics', 'Cardiology', 'Dermatology', 'Orthopedics']), 'photo' => null],
                    ],
                    'patients' => [
                        'label' => 'Patients', 'seed_count' => 24,
                        'fields' => ['name' => 'string', 'age' => 'integer', 'gender' => 'string (male|female)', 'contact' => 'string'],
                        'seed' => fn(int $i, array $s) => ['name' => 'Patient ' . $i, 'age' => random_int(1, 90), 'gender' => apisbx_rand_pick(['male', 'female']), 'contact' => '07' . random_int(10000000, 99999999)],
                    ],
                    'appointments' => [
                        'label' => 'Appointments', 'seed_count' => 16,
                        'fields' => ['patient_id' => 'integer', 'doctor_id' => 'integer', 'scheduled_at' => 'datetime', 'status' => 'string (scheduled|done|cancelled)'],
                        'seed' => fn(int $i, array $s) => ['patient_id' => apisbx_rand_pick($s['patients'] ?: [1]), 'doctor_id' => apisbx_rand_pick($s['doctors'] ?: [1]), 'scheduled_at' => gmdate('Y-m-d H:i:s', time() + random_int(-5, 10) * 86400), 'status' => apisbx_rand_pick(['scheduled', 'done', 'cancelled'])],
                    ],
                    'prescriptions' => [
                        'label' => 'Prescriptions', 'seed_count' => 10,
                        'fields' => ['appointment_id' => 'integer', 'medication' => 'string', 'dosage' => 'string', 'notes' => 'string'],
                        'seed' => fn(int $i, array $s) => ['appointment_id' => apisbx_rand_pick($s['appointments'] ?: [1]), 'medication' => apisbx_rand_pick(['Amoxicillin', 'Paracetamol', 'Ibuprofen', 'Metformin']), 'dosage' => random_int(1, 3) . 'x daily', 'notes' => 'Take after meals.'],
                    ],
                ],
            ],
        ];
    }

    function apisbx_template(string $key): ?array
    {
        $all = apisbx_templates();
        return $all[$key] ?? null;
    }
}
