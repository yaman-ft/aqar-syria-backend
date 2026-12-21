<?php

return [
    'max_profiles_per_user' => (int) env('PREFERENCE_PROFILE_LIMIT', 10),
    'attribute_weight' => (int) env('MATCH_ATTRIBUTE_WEIGHT', 1),
    'amenity_weight' => (int) env('MATCH_AMENITY_WEIGHT', 1),
];
