<?php

return [
    'max_images' => (int) env('PROPERTY_MEDIA_MAX_IMAGES', 15),
    'max_kilobytes' => (int) env('PROPERTY_MEDIA_MAX_KILOBYTES', 5120),
    'max_dimension' => 6000,
    'max_pixels' => 16_000_000,
    'display_dimension' => 1920,
    'thumbnail_dimension' => 400,
    'disk' => env('PROPERTY_MEDIA_DISK', 'property-media'),
];
