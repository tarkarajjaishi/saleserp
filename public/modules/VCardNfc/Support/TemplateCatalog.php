<?php

namespace Modules\VCardNfc\Support;

final class TemplateCatalog
{
    public static function all(): array
    {
        return [
            'default' => 'Default',
            'minimal' => 'Minimal',
            'corporate' => 'Corporate',
            'executive' => 'Executive',
            'luxury' => 'Luxury',
            'personal' => 'Personal',
            'creator' => 'Creator',
            'freelancer' => 'Freelancer',
            'consultant' => 'Consultant',
            'studio' => 'Studio',
            'tech-startup' => 'Tech Startup',
            'photographer' => 'Photographer',
            'real-estate' => 'Real Estate',
            'restaurant-chef' => 'Restaurant Chef',
            'medical' => 'Medical',
            'fitness' => 'Fitness',
            'beauty' => 'Beauty',
            'education' => 'Education',
            'hospitality' => 'Hospitality',
            'speaker' => 'Speaker',
        ];
    }

    public static function contains(?string $key): bool
    {
        return $key !== null && array_key_exists($key, self::all());
    }
}
