<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Services\SettingService;

class StoreSectionService
{
    public const SETTING_TYPE = 'store_sections';

    public const ALLOWED_TYPES = [
        'top_bar',
        'hero',
        'trust_pillars',
        'categories',
        'catalog',
        'about_inquiry',
        'footer',
        'custom_cta',
        'custom_cards',
    ];

    public function __construct(
        protected SettingService $settingService,
    ) {}

    /**
     * Retrieve all sections for ERP administration.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAdminSections(): array
    {
        $setting = $this->settingService->getByType(self::SETTING_TYPE, [
            'sections' => $this->defaultSections(),
        ]);

        $raw = is_array($setting->data['sections'] ?? null)
            ? $setting->data['sections']
            : $this->defaultSections();

        return $this->normalizeSections($raw);
    }

    /**
     * Retrieve visible sections in configured order for the public storefront.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPublicSections(): array
    {
        return array_values(array_filter(
            $this->getAdminSections(),
            static fn (array $section): bool => (bool) ($section['is_visible'] ?? true)
        ));
    }

    /**
     * Persist updated sections order, visibility, and content.
     *
     * @param  array<int, array<string, mixed>>  $sections
     * @return array<int, array<string, mixed>>
     */
    public function updateSections(array $sections): array
    {
        $normalized = $this->normalizeSections($sections);

        $setting = $this->settingService->updateByType(self::SETTING_TYPE, [
            'sections' => $normalized,
        ]);

        return $this->normalizeSections(
            is_array($setting->data['sections'] ?? null) ? $setting->data['sections'] : $normalized
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $sections
     * @return array<int, array<string, mixed>>
     */
    private function normalizeSections(array $sections): array
    {
        $normalized = [];

        foreach ($sections as $index => $section) {
            if (! is_array($section)) {
                continue;
            }

            $type = (string) ($section['type'] ?? '');
            if (! in_array($type, self::ALLOWED_TYPES, true)) {
                continue;
            }

            $id = trim((string) ($section['id'] ?? ''));
            if ($id === '') {
                $id = $type.'_'.($index + 1);
            }

            $normalized[] = [
                'id' => $id,
                'type' => $type,
                'is_visible' => (bool) ($section['is_visible'] ?? true),
                'is_custom' => in_array($type, ['custom_cta', 'custom_cards'], true),
                'data' => is_array($section['data'] ?? null) ? $section['data'] : [],
            ];
        }

        if ($normalized === []) {
            return $this->defaultSections();
        }

        $types = array_column($normalized, 'type');
        if (! in_array('top_bar', $types, true)) {
            array_unshift($normalized, $this->defaultSections()[0]);
        }
        if (! in_array('footer', $types, true)) {
            $normalized[] = $this->defaultFooterSection();
        }

        return $normalized;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function defaultSections(): array
    {
        return [
            [
                'id' => 'top_bar',
                'type' => 'top_bar',
                'is_visible' => true,
                'is_custom' => false,
                'data' => [
                    'phone' => '01229619599',
                    'is_animated' => false,
                    'items' => [
                        ['icon' => 'truck', 'text' => 'توصيل سريع لجميع محافظات مصر'],
                        ['icon' => 'pin', 'text' => '29 شارع عبد الخالق ثروت، وسط البلد'],
                    ],
                ],
            ],
            [
                'id' => 'hero',
                'type' => 'hero',
                'is_visible' => true,
                'is_custom' => false,
                'data' => [
                    'badge_text' => 'إصدارات قانونية محققة · تحديثات ٢٠٢٥ – ٢٠٢٦',
                    'title_prefix' => 'مرجعك الأول للموسوعات',
                    'title_highlight' => 'والإصدارات القانونية',
                    'title_suffix' => 'في مصر والعالم العربي',
                    'description' => 'نضع بين يدي السادة القضاة والمحامين والباحثين القانونيين أمهات الكتب الفقهية، شروح القوانين المصرية والعربية، وصيغ المذكرات والدعاوى في طبعات محققة وتجليد فاخر يليق بمكتبتك القانونية.',
                    'primary_cta_text' => 'تصفح الفهرس الكامل',
                    'primary_cta_href' => '#catalog',
                    'secondary_cta_text' => 'تصفح الأقسام القانونية',
                    'secondary_cta_href' => '#categories',
                    'featured_badge_text' => 'إصدار مختار',
                    'featured_book_ids' => [],
                    'stats' => [
                        ['value' => '+30', 'label' => 'عاماً من النشر القانوني'],
                        ['value' => '100%', 'label' => 'طبعات محققة ومعتمدة'],
                        ['value' => '27', 'label' => 'محافظة شحن سريع ومؤمّن'],
                    ],
                ],
            ],
            [
                'id' => 'trust_pillars',
                'type' => 'trust_pillars',
                'is_visible' => true,
                'is_custom' => false,
                'data' => [
                    'items' => [
                        [
                            'icon' => 'seal',
                            'title' => 'تحقيق ومراجعة قضائية',
                            'description' => 'نصوص مدققة ومزودة بأحدث مبادئ محكمة النقض والإدارية العليا.',
                        ],
                        [
                            'icon' => 'book',
                            'title' => 'طبعات فاخرة أصلية',
                            'description' => 'ورق شمواه مريح للعين وتجليد جلدي مذهب يدوم لسنوات.',
                        ],
                        [
                            'icon' => 'package',
                            'title' => 'شحن مؤمّن لجميع المحافظات',
                            'description' => 'تغليف خاص يحفظ الكتب والموسوعات حتى باب مكتبك أو منزلك.',
                        ],
                        [
                            'icon' => 'search',
                            'title' => 'خدمة توفير المراجع النادرة',
                            'description' => 'فريق متخصص لمساعدة الباحثين في توفير الطبعات النادرة والرسائل العلمية.',
                        ],
                    ],
                ],
            ],
            [
                'id' => 'categories',
                'type' => 'categories',
                'is_visible' => true,
                'is_custom' => false,
                'data' => [
                    'eyebrow' => 'تصفح حسب التخصص',
                    'title' => 'الأقسام والفروع القانونية',
                    'subtitle' => 'اختر الفرع القانوني لاستعراض كافة الموسوعات والشروح المتخصصة في مكتبة دار القاضي.',
                ],
            ],
            [
                'id' => 'catalog',
                'type' => 'catalog',
                'is_visible' => true,
                'is_custom' => false,
                'data' => [
                    'eyebrow' => 'فهرس المكتبة',
                    'title' => 'الإصدارات والمراجع القانونية',
                ],
            ],
            [
                'id' => 'about_inquiry',
                'type' => 'about_inquiry',
                'is_visible' => true,
                'is_custom' => false,
                'data' => [
                    'eyebrow' => 'عن مكتبة دار القاضي',
                    'title' => 'في قلب وسط البلد، على بُعد خطوات من دور القضاء',
                    'description' => 'منذ تأسيسها في شارع عبد الخالق ثروت بوسط القاهرة، تحرص مكتبة دار القاضي على تقديم أمهات المراجع القانونية وموسوعات كبار فقهاء القانون المصري والعربي، مع متابعة مستمرة لأحدث التشريعات وأحكام محكمة النقض ومجلس الدولة.',
                    'address_title' => 'المقر الرئيسي',
                    'address_text' => '29 شارع عبد الخالق ثروت، وسط البلد، القاهرة',
                    'hours_title' => 'مواعيد العمل',
                    'hours_text' => 'السبت – الخميس: 9:30 صباحاً حتى 9:30 مساءً',
                    'form_title' => 'استفسر عن كتاب أو اطلب قائمة الإصدارات',
                    'show_inquiry_form' => true,
                ],
            ],
            $this->defaultFooterSection(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultFooterSection(): array
    {
        return [
            'id' => 'footer',
            'type' => 'footer',
            'is_visible' => true,
            'is_custom' => false,
            'data' => [
                'headline' => 'أكبر مكتبة متخصصة في القانون في مصر… مكتبة القاضي!',
                'highlights' => [
                    'بتدور على كتاب قانوني معين؟',
                    'محتاج رسالة ماجستير أو دكتوراه؟',
                    'عايز مرجع موثوق يساعدك في دراستك أو شغلك القانوني؟',
                ],
                'description' => 'في مكتبة القاضي هتلاقي مجموعة مميزة من الكتب والمراجع القانونية، ورسائل الماجستير والدكتوراه، بخبرة تمتد لأكثر من 30 عامًا في خدمة القانون وأهله. 👨‍⚖️📚',
                'tagline' => 'لأننا مؤمنين إن المرجع الصح… هو أول خطوة في طريق النجاح. ⚖️📖',
                'address' => '29 شارع عبد الخالق ثروت – وسط البلد – القاهرة',
                'phone' => '01229619599',
                'bottom_tagline' => 'طبعات محققة · تجليد فاخر · شحن لجميع المحافظات',
            ],
        ];
    }
}
