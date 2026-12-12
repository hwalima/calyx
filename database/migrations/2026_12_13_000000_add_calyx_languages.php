<?php

use App\Models\Language;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds the languages Calyx offers. Each starts with an empty translation file,
 * so it shows English until an admin fills it in (by hand or with AI translation).
 * Existing languages are left untouched.
 */
return new class extends Migration
{
    private array $languages = [
        'af' => 'Afrikaans',
        'zu' => 'isiZulu',
        'xh' => 'isiXhosa',
        'st' => 'Sesotho',
        'tn' => 'Setswana',
        'sn' => 'chiShona',
        'nd' => 'isiNdebele',
        'sw' => 'Kiswahili',
        'pt' => 'Português',
        'fr' => 'Français',
        'es' => 'Español',
        'de' => 'Deutsch',
        'ar' => 'العربية',
        'hi' => 'हिन्दी',
        'zh' => '中文',
    ];

    public function up(): void
    {
        foreach ($this->languages as $code => $name) {
            if (!Language::where('code', $code)->exists() && !Language::where('name', $name)->exists()) {
                Language::create([
                    'name' => $name,
                    'code' => $code,
                    'rtl' => $code === 'ar' ? 1 : 0,
                    'status' => 1,
                    'default' => 0,
                ]);
            }

            $path = resource_path("lang/$code.json");
            if (!file_exists($path)) {
                file_put_contents($path, '{}');
            }
        }
    }

    public function down(): void
    {
        // Languages may have translations by now; removing them is left to the admin screen.
    }
};
