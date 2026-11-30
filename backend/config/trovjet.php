<?php

return [

    'khr_per_usd' => (float) env('KHR_PER_USD', 4100),

    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3001'),

    'admin_frontend_url' => env('ADMIN_FRONTEND_URL', 'http://localhost:3002'),

    'cloudinary' => [
        'url' => env('CLOUDINARY_URL'),
        'cloud_name' => env('CLOUDINARY_CLOUD_NAME'),
        'api_key' => env('CLOUDINARY_API_KEY'),
        'api_secret' => env('CLOUDINARY_API_SECRET'),
        'food_folder' => env('CLOUDINARY_FOOD_FOLDER', 'image_food24kh/foods/white-bg'),
    ],

];
