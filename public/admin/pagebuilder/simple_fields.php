<?php
/** Shared by simple.php (renders the field form) and simple_api.php (serves/saves values) — no
 *  side effects, safe to require from either without triggering the API's action dispatch. */

function pb_simple_fields(): array
{
    return [
        'homepage' => ['title' => 'Homepage', 'url' => '/', 'fields' => [
            ['key' => 'hero.eyebrow', 'label' => 'Eyebrow text', 'type' => 'text'],
            ['key' => 'hero.accent', 'label' => 'Accent headline', 'type' => 'text'],
            ['key' => 'hero.title', 'label' => 'Main headline', 'type' => 'text'],
            ['key' => 'hero.text', 'label' => 'Subtitle', 'type' => 'textarea'],
            ['key' => 'hero.cta1_label', 'label' => 'Primary button text', 'type' => 'text'],
            ['key' => 'hero.cta2_label', 'label' => 'Secondary button text', 'type' => 'text'],
            ['key' => 'hero.btn_color', 'label' => 'Primary button colour', 'type' => 'color'],
            ['key' => 'hero.btn_size', 'label' => 'Primary button text size (e.g. 1rem)', 'type' => 'text'],
        ]],
        'courses' => ['title' => 'Courses listing', 'url' => '/courses', 'fields' => [
            ['key' => 'courses.eyebrow', 'label' => 'Eyebrow text', 'type' => 'text'],
            ['key' => 'courses.title', 'label' => 'Headline', 'type' => 'text'],
            ['key' => 'courses.text', 'label' => 'Subtitle', 'type' => 'textarea'],
        ]],
        'about' => ['title' => 'About', 'url' => '/about', 'fields' => [
            ['key' => 'about.eyebrow', 'label' => 'Eyebrow text', 'type' => 'text'],
            ['key' => 'about.title', 'label' => 'Headline', 'type' => 'text'],
            ['key' => 'about.subhead', 'label' => 'Sub-headline', 'type' => 'text'],
            ['key' => 'about.text', 'label' => 'First paragraph', 'type' => 'textarea'],
        ]],
        'contact' => ['title' => 'Contact', 'url' => '/contact', 'fields' => [
            ['key' => 'contact.title', 'label' => 'Headline', 'type' => 'text'],
            ['key' => 'contact.text', 'label' => 'Subtitle', 'type' => 'textarea'],
        ]],
    ];
}
