<?php

namespace App\Services;

use App\Models\Course\Course;
use App\Models\Footer;
use App\Models\FooterItem;
use App\Models\Navbar;
use App\Models\NavbarItem;
use App\Models\Page;
use App\Models\Setting;
use App\Support\DashboardWelcomeOverlay;
use App\Support\LandingOverlay;
use App\Support\PefPackageSettings;
use App\Support\SiteAlert;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SettingsService extends MediaService
{
    public function getSetting(array $params)
    {
        return DB::transaction(function () use ($params) {
            $settings = Setting::when(array_key_exists('type', $params), function ($query) use ($params) {
                return $query->where('type', $params['type']);
            })
                ->when(array_key_exists('sub_type', $params), function ($query) use ($params) {
                    return $query->where('sub_type', $params['sub_type']);
                })
                ->first();

            return $settings;
        }, 5);
    }

    public function getSettings(array $params)
    {
        return DB::transaction(function () use ($params) {
            $settings = Setting::when(array_key_exists('type', $params), function ($query) use ($params) {
                return $query->where('type', $params['type']);
            })
                ->when(array_key_exists('sub_type', $params), function ($query) use ($params) {
                    return $query->where('sub_type', $params['sub_type']);
                })
                ->get();

            return $settings;
        }, 5);
    }

    public function systemUpdate(array $data, string $id)
    {
        return DB::transaction(function () use ($data, $id) {
            $setting = Setting::find($id);
            $existing = is_array($setting?->fields) ? $setting->fields : [];

            if ($this->isUploadedFavicon($data['new_favicon'] ?? null)) {
                $data['favicon'] = $this->persistUploadedFavicon($setting, $data['new_favicon']);
            } elseif (($data['new_favicon'] ?? null) instanceof UploadedFile) {
                throw ValidationException::withMessages([
                    'new_favicon' => $data['new_favicon']->getErrorMessage()
                        ?: 'The favicon could not be uploaded. Use a PNG under 4 MB, then click Save Changes.',
                ]);
            } else {
                // Keep the stored path. The form posts a preview URL that must not overwrite a saved favicon.
                $data['favicon'] = $existing['favicon'] ?? null;
            }

            if (array_key_exists('new_banner', $data) && $data['new_banner']) {
                $data['banner'] = $this->addNewDeletePrev($setting, $data['new_banner'], 'banner');
            } else {
                $data['banner'] = $existing['banner'] ?? ($data['banner'] ?? null);
            }

            $filteredData = Arr::except($data, [
                'new_logo',
                'new_logo_dark',
                'new_logo_light',
                'new_logo_navbar',
                'new_logo_footer',
                'new_logo_auth',
                'new_logo_dashboard',
                'new_logo_certificate',
                'new_favicon',
                'new_banner',
                'direction',
            ]);

            if (array_key_exists('companion_auto_enroll_enabled', $filteredData)) {
                $filteredData['companion_auto_enroll_enabled'] = filter_var(
                    $filteredData['companion_auto_enroll_enabled'],
                    FILTER_VALIDATE_BOOLEAN
                );
            }

            if (array_key_exists('companion_course_id', $filteredData)) {
                $companionCourseId = $filteredData['companion_course_id'];
                $filteredData['companion_course_id'] = ($companionCourseId === '' || $companionCourseId === null || (int) $companionCourseId <= 0)
                    ? null
                    : (int) $companionCourseId;
            }

            if (array_key_exists('pef_enabled', $filteredData)) {
                $filteredData['pef_enabled'] = filter_var(
                    $filteredData['pef_enabled'],
                    FILTER_VALIDATE_BOOLEAN
                );
            }

            if (array_key_exists('pef_access_duration', $filteredData)) {
                $duration = (string) $filteredData['pef_access_duration'];

                if (! in_array($duration, PefPackageSettings::DURATIONS, true)) {
                    throw ValidationException::withMessages([
                        'pef_access_duration' => 'Choose an access period from the list.',
                    ]);
                }

                $filteredData['pef_access_duration'] = $duration;
            }

            if (array_key_exists('pef_course_ids', $filteredData)) {
                $filteredData['pef_course_ids'] = $this->normalizePefCourseIds($filteredData['pef_course_ids']);
            }

            if (array_key_exists('site_alert_enabled', $filteredData) || array_key_exists('site_alert_message', $filteredData)) {
                $alert = SiteAlert::fromFields($filteredData);
                $filteredData['site_alert_enabled'] = $alert['enabled'];
                $filteredData['site_alert_message'] = $alert['message'];
            }

            foreach (self::enrollmentSettingKeys() as $key) {
                if (array_key_exists($key, $existing)) {
                    $filteredData[$key] = $existing[$key];
                } else {
                    unset($filteredData[$key]);
                }
            }

            $setting->update(['fields' => $filteredData]);

            return $setting;
        }, 5);
    }

    /**
     * PEF and companion auto-enroll are edited under Enrollments.
     * A Settings save must not change them.
     *
     * @return list<string>
     */
    public static function enrollmentSettingKeys(): array
    {
        return [
            'companion_auto_enroll_enabled',
            'companion_course_id',
            'companion_source_course_ids',
            'pef_enabled',
            'pef_course_ids',
            'pef_access_duration',
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function updateEnrollmentSettings(array $changes): Setting
    {
        return DB::transaction(function () use ($changes) {
            $setting = Setting::query()->where('type', 'system')->firstOrFail();
            $existing = is_array($setting->fields) ? $setting->fields : [];
            $normalized = $this->normalizeEnrollmentSettings($changes);
            $setting->update([
                'fields' => array_merge($existing, $normalized),
            ]);

            return $setting->fresh();
        }, 5);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeEnrollmentSettings(array $data): array
    {
        $normalized = [];

        if (array_key_exists('companion_auto_enroll_enabled', $data)) {
            $normalized['companion_auto_enroll_enabled'] = filter_var(
                $data['companion_auto_enroll_enabled'],
                FILTER_VALIDATE_BOOLEAN
            );
        }

        if (array_key_exists('companion_course_id', $data)) {
            $companionCourseId = $data['companion_course_id'];
            $normalized['companion_course_id'] = ($companionCourseId === '' || $companionCourseId === null || (int) $companionCourseId <= 0)
                ? null
                : (int) $companionCourseId;
        }

        if (array_key_exists('companion_source_course_ids', $data)) {
            $companionCourseId = $normalized['companion_course_id'] ?? null;
            $sourceCourseIds = $this->normalizePefCourseIds($data['companion_source_course_ids']);

            if ($companionCourseId !== null) {
                $sourceCourseIds = array_values(array_filter(
                    $sourceCourseIds,
                    fn (int $id) => $id !== $companionCourseId
                ));
            }

            $normalized['companion_source_course_ids'] = $sourceCourseIds;
        }

        if (array_key_exists('pef_enabled', $data)) {
            $normalized['pef_enabled'] = filter_var($data['pef_enabled'], FILTER_VALIDATE_BOOLEAN);
        }

        if (array_key_exists('pef_access_duration', $data)) {
            $duration = (string) $data['pef_access_duration'];

            if (! in_array($duration, PefPackageSettings::DURATIONS, true)) {
                throw ValidationException::withMessages([
                    'pef_access_duration' => 'Choose an access period from the list.',
                ]);
            }

            $normalized['pef_access_duration'] = $duration;
        }

        if (array_key_exists('pef_course_ids', $data)) {
            $normalized['pef_course_ids'] = $this->normalizePefCourseIds($data['pef_course_ids']);
        }

        return $normalized;
    }

    /**
     * @return list<int>
     */
    private function normalizePefCourseIds(mixed $ids): array
    {
        if ($ids === null || $ids === '') {
            return [];
        }

        if (! is_array($ids)) {
            $ids = [$ids];
        }

        $normalized = [];

        foreach ($ids as $id) {
            $courseId = (int) $id;

            if ($courseId > 0) {
                $normalized[] = $courseId;
            }
        }

        $normalized = array_values(array_unique($normalized));

        if ($normalized === []) {
            return [];
        }

        $existing = Course::query()->whereIn('id', $normalized)->pluck('id')->all();

        return array_values(array_filter(
            $normalized,
            fn (int $id) => in_array($id, $existing, true)
        ));
    }

    private function isUploadedFavicon(mixed $value): bool
    {
        return $value instanceof UploadedFile && $value->isValid();
    }

    private function persistUploadedFavicon(Setting $setting, UploadedFile $file): string
    {
        $sourcePath = $file->getRealPath();

        if (! $sourcePath || ! is_file($sourcePath)) {
            throw ValidationException::withMessages([
                'new_favicon' => 'The favicon file could not be read. Please choose it again and click Save Changes.',
            ]);
        }

        try {
            \App\Support\FaviconFiles::writeFromImageFile($sourcePath);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages([
                'new_favicon' => $exception->getMessage(),
            ]);
        }

        try {
            $this->addNewDeletePrev($setting, $file, 'favicon');
        } catch (\Throwable) {
            // Public files are what the browser tab uses. Cloud storage is optional.
        }

        return '/favicon.png';
    }

    public function paymentUpdate(array $data, string $id)
    {
        return DB::transaction(function () use ($data, $id) {
            return Setting::find($id)->update(['fields' => $data]);
        }, 5);
    }

    public function smtpUpdate(array $data, string $id)
    {
        return DB::transaction(function () use ($data, $id) {
            testSmtpConnection($data);

            return Setting::find($id)->update(['fields' => $data]);
        }, 5);
    }

    public function storageUpdate(array $data, string $id)
    {
        return DB::transaction(function () use ($data, $id) {
            return Setting::find($id)->update(['fields' => $data]);
        }, 5);
    }

    public function bunnyStreamUpdate(array $data, string $id)
    {
        return DB::transaction(function () use ($data, $id) {
            return Setting::find($id)->update(['fields' => $data]);
        }, 5);
    }

    public function authUpdate(array $data, string $id)
    {
        return DB::transaction(function () use ($data, $id) {
            return Setting::find($id)->update(['fields' => $data]);
        }, 5);
    }

    public function zoomConfigUpdate(array $data, string $id)
    {
        return DB::transaction(function () use ($data, $id) {
            return Setting::find($id)->update(['fields' => $data]);
        }, 5);
    }

    public function homePagesSelect(array $data, string $id)
    {
        return DB::transaction(function () use ($data, $id) {
            $setting = Setting::find($id);

            if (! $setting) {
                return false;
            }

            $fields = is_array($setting->fields) ? $setting->fields : [];

            return $setting->update([
                'fields' => array_merge($fields, $data),
            ]);
        }, 5);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateLandingOverlay(array $data): Setting
    {
        return DB::transaction(function () use ($data) {
            $setting = Setting::where('type', 'home_page')->firstOrFail();
            $fields = is_array($setting->fields) ? $setting->fields : [];
            $overlay = LandingOverlay::fromFields($data);

            unset($overlay['overlay_version']);

            $setting->update([
                'fields' => array_merge($fields, $overlay),
            ]);

            return $setting->fresh();
        }, 5);
    }

    public function getOrCreateDashboardWelcomeOverlaySetting(): Setting
    {
        $setting = Setting::where('type', 'dashboard_welcome_overlay')->first();

        if ($setting) {
            return $setting;
        }

        return Setting::create([
            'type' => 'dashboard_welcome_overlay',
            'sub_type' => 'default',
            'title' => 'Dashboard welcome overlay',
            'fields' => DashboardWelcomeOverlay::defaults(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDashboardWelcomeOverlay(array $data): Setting
    {
        return DB::transaction(function () use ($data) {
            $setting = $this->getOrCreateDashboardWelcomeOverlaySetting();
            $fields = is_array($setting->fields) ? $setting->fields : [];
            $overlay = DashboardWelcomeOverlay::fromFields(array_merge($fields, $data));

            if (! empty($data['clear_poster'])) {
                $prevMedia = $setting->getMedia('*', ['name' => 'dashboard_welcome_poster'])->first();
                if ($prevMedia) {
                    $prevMedia->delete();
                }
                $overlay['poster_url'] = '';
            }

            if (! empty($data['new_poster'])) {
                $overlay['poster_url'] = $this->addNewDeletePrev($setting, $data['new_poster'], 'dashboard_welcome_poster');
            }

            unset($overlay['version'], $data['new_poster'], $data['clear_poster']);

            $setting->update([
                'fields' => [
                    'enabled' => $overlay['enabled'],
                    'headline' => $overlay['headline'],
                    'body' => $overlay['body'],
                    'cta_label' => $overlay['cta_label'],
                    'cta_url' => $overlay['cta_url'],
                    'poster_url' => $overlay['poster_url'],
                    'video_type' => $overlay['video_type'],
                    'video_url' => $overlay['video_url'],
                    'autoplay_muted' => $overlay['autoplay_muted'],
                ],
            ]);

            return $setting->fresh();
        }, 5);
    }

    public function customPagesCreate(array $data)
    {
        return DB::transaction(function () use ($data) {
            $data['type'] = $data['type'] ?? 'inner_page';
            $data['description'] = $data['description'] ?? '';

            return Page::create($data);
        }, 5);
    }

    public function customPagesUpdate(array $data, string $id)
    {
        return DB::transaction(function () use ($data, $id) {
            $page = Page::findOrFail($id);

            if ($page->isProtectedInnerPage()) {
                $data['slug'] = $page->slug;
                $data['active'] = true;
            }

            $data['description'] = $data['description'] ?? '';

            return $page->update($data);
        }, 5);
    }

    public function customPagesDestroy(string $id)
    {
        return DB::transaction(function () use ($id) {
            $page = Page::findOrFail($id);

            if ($page->isProtectedInnerPage()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'page' => 'This page is required by the site and cannot be deleted.',
                ]);
            }

            return $page->delete();
        }, 5);
    }

    public function getNavbar(string $slug)
    {
        return DB::transaction(function () use ($slug) {
            return Navbar::where('slug', $slug)
                ->where('active', true)
                ->with('navbarItems')
                ->first();
        }, 5);
    }

    public function getFooter(string $slug)
    {
        return DB::transaction(function () use ($slug) {
            return Footer::where('slug', $slug)
                ->where('active', true)
                ->with('footerItems')
                ->first();
        }, 5);
    }

    /**
     * Create a new navbar item.
     */
    public function createNavbarItem(Navbar $navbar, array $data)
    {
        return DB::transaction(function () use ($navbar, $data) {
            // Handle different types of navbar items
            if ($data['type'] === 'dropdown') {
                // For dropdown items, filter out empty items and keep as array (Laravel will auto-convert to JSON)
                if (isset($data['items']) && is_array($data['items']) && ! empty($data['items'])) {
                    // Filter out empty items
                    $filteredItems = array_filter($data['items'], function ($item) {
                        return ! empty($item['title']) && ! empty($item['url']);
                    });
                    $data['items'] = array_values($filteredItems);
                } else {
                    $data['items'] = [];
                }
                $data['value'] = null; // Dropdowns don't use value field
            } elseif ($data['type'] === 'action') {
                // For action types, clear both value and items fields
                $data['value'] = null;
                $data['items'] = null;
            } else {
                // For URL types, clear items field
                $data['items'] = null;
            }

            $navbarItem = NavbarItem::create([
                'navbar_id' => $navbar->id,
                ...$data,
            ]);

            return $navbarItem;
        }, 5);
    }

    /**
     * Update a navbar item.
     */
    public function updateNavbarItem(NavbarItem $item, array $data)
    {
        return DB::transaction(function () use ($item, $data) {
            // Handle different types of navbar items
            if ($data['type'] === 'dropdown') {
                // For dropdown items, filter out empty items and keep as array (Laravel will auto-convert to JSON)
                if (isset($data['items']) && is_array($data['items']) && ! empty($data['items'])) {
                    // Filter out empty items
                    $filteredItems = array_filter($data['items'], function ($item) {
                        return ! empty($item['title']) && ! empty($item['url']);
                    });
                    $data['items'] = array_values($filteredItems);
                } else {
                    $data['items'] = [];
                }
                $data['value'] = null; // Dropdowns don't use value field
            } elseif ($data['type'] === 'action') {
                // For action types, clear both value and items fields
                $data['value'] = null;
                $data['items'] = null;
            } else {
                // For URL types, clear items field
                $data['items'] = null;
            }

            $item->update($data);

            return $item->fresh();
        }, 5);
    }

    /**
     * Delete a navbar item.
     */
    public function deleteNavbarItem(NavbarItem $item)
    {
        return DB::transaction(function () use ($item) {
            return $item->delete();
        }, 5);
    }

    /**
     * Reorder navbar items.
     */
    public function reorderNavbarItems(array $sortedData)
    {
        foreach ($sortedData as $value) {
            NavbarItem::where('id', $value['id'])->update([
                'sort' => $value['sort'],
            ]);
        }
    }

    /**
     * Move a navbar item up or down.
     */
    public function moveNavbarItem(NavbarItem $item, string $direction)
    {
        return DB::transaction(function () use ($item, $direction) {
            $currentSort = $item->sort;
            $navbar = $item->navbar;

            if ($direction === 'up') {
                // Find the item with the next lower sort value
                $targetItem = NavbarItem::where('navbar_id', $navbar->id)
                    ->where('sort', '<', $currentSort)
                    ->orderBy('sort', 'desc')
                    ->first();
            } else { // down
                // Find the item with the next higher sort value
                $targetItem = NavbarItem::where('navbar_id', $navbar->id)
                    ->where('sort', '>', $currentSort)
                    ->orderBy('sort', 'asc')
                    ->first();
            }

            if ($targetItem) {
                // Swap the sort values
                $targetSort = $targetItem->sort;

                $targetItem->update(['sort' => $currentSort]);
                $item->update(['sort' => $targetSort]);
            }

            return true;
        }, 5);
    }

    /**
     * Get navbar with items, optionally filtered by type.
     */
    public function getNavbarWithItems(string $slug, ?string $type = null)
    {
        return DB::transaction(function () use ($slug, $type) {
            $query = Navbar::where('slug', $slug)
                ->where('active', true)
                ->with(['navbarItems' => function ($query) use ($type) {
                    $query->where('active', true)
                        ->when($type, function ($q) use ($type) {
                            return $q->where('type', $type);
                        })
                        ->orderBy('sort', 'asc');
                }]);

            return $query->first();
        }, 5);
    }

    /**
     * Toggle navbar item active status.
     */
    public function toggleNavbarItemStatus(NavbarItem $item)
    {
        return DB::transaction(function () use ($item) {
            $item->update(['active' => ! $item->active]);

            return $item->fresh();
        }, 5);
    }

    /**
     * Duplicate a navbar item.
     */
    public function duplicateNavbarItem(NavbarItem $item)
    {
        return DB::transaction(function () use ($item) {
            $maxSort = NavbarItem::where('navbar_id', $item->navbar_id)->max('sort');

            return NavbarItem::create([
                'navbar_id' => $item->navbar_id,
                'type' => $item->type,
                'slug' => $item->slug.'_copy',
                'title' => $item->title.' (Copy)',
                'value' => $item->value,
                'items' => $item->items,
                'sort' => $maxSort + 1,
                'active' => true,
            ]);
        }, 5);
    }

    /**
     * Create a new footer item.
     */
    public function createFooterItem(Footer $footer, array $data)
    {
        return DB::transaction(function () use ($footer, $data) {
            // Handle different types of footer items
            if ($data['type'] === 'list') {
                // For list items, filter out empty items and keep as array (Laravel will auto-convert to JSON)
                if (isset($data['items']) && is_array($data['items']) && ! empty($data['items'])) {
                    // Filter out empty items
                    $filteredItems = array_filter($data['items'], function ($item) {
                        return ! empty($item['title']) && (! isset($item['url']) || ! empty($item['url']));
                    });
                    $data['items'] = array_values($filteredItems);
                } else {
                    $data['items'] = [];
                }
            } elseif ($data['type'] === 'social_media') {
                // For social media items, ensure icon and url are provided
                if (isset($data['items']) && is_array($data['items']) && ! empty($data['items'])) {
                    $filteredItems = array_filter($data['items'], function ($item) {
                        return ! empty($item['title']) && ! empty($item['url']) && ! empty($item['icon']);
                    });
                    $data['items'] = array_values($filteredItems);
                } else {
                    $data['items'] = [];
                }
            } elseif ($data['type'] === 'payment_methods') {
                // For payment methods, ensure image is provided
                if (isset($data['items']) && is_array($data['items']) && ! empty($data['items'])) {
                    $filteredItems = array_filter($data['items'], function ($item) {
                        return ! empty($item['image']);
                    });
                    $data['items'] = array_values($filteredItems);
                } else {
                    $data['items'] = [];
                }
            } elseif ($data['type'] === 'copyright') {
                // For copyright type, clear items field
                $data['items'] = [];
            } else {
                // For other types, keep items as is or empty array
                if (! isset($data['items']) || ! is_array($data['items'])) {
                    $data['items'] = [];
                }
            }

            $footerItem = FooterItem::create([
                'footer_id' => $footer->id,
                ...$data,
            ]);

            return $footerItem;
        }, 5);
    }

    /**
     * Update an existing footer item.
     */
    public function updateFooterItem(FooterItem $item, array $data)
    {
        return DB::transaction(function () use ($item, $data) {
            // Handle different types of footer items
            if ($data['type'] === 'list') {
                // For list items, filter out empty items and keep as array (Laravel will auto-convert to JSON)
                if (isset($data['items']) && is_array($data['items']) && ! empty($data['items'])) {
                    // Filter out empty items
                    $filteredItems = array_filter($data['items'], function ($item) {
                        return ! empty($item['title']) && (! isset($item['url']) || ! empty($item['url']));
                    });
                    $data['items'] = array_values($filteredItems);
                } else {
                    $data['items'] = [];
                }
            } elseif ($data['type'] === 'social_media') {
                // For social media items, ensure icon and url are provided
                if (isset($data['items']) && is_array($data['items']) && ! empty($data['items'])) {
                    $filteredItems = array_filter($data['items'], function ($item) {
                        return ! empty($item['title']) && ! empty($item['url']) && ! empty($item['icon']);
                    });
                    $data['items'] = array_values($filteredItems);
                } else {
                    $data['items'] = [];
                }
            } elseif ($data['type'] === 'payment_methods') {
                // For payment methods, ensure image is provided
                if (isset($data['items']) && is_array($data['items']) && ! empty($data['items'])) {
                    $filteredItems = array_filter($data['items'], function ($item) {
                        return ! empty($item['image']);
                    });
                    $data['items'] = array_values($filteredItems);
                } else {
                    $data['items'] = [];
                }
            } elseif ($data['type'] === 'copyright') {
                // For copyright type, clear items field
                $data['items'] = [];
            } else {
                // For other types, keep items as is or empty array
                if (! isset($data['items']) || ! is_array($data['items'])) {
                    $data['items'] = [];
                }
            }

            $item->update($data);

            return $item->fresh();
        }, 5);
    }

    /**
     * Delete a footer item.
     */
    public function deleteFooterItem(FooterItem $item)
    {
        return DB::transaction(function () use ($item) {
            return $item->delete();
        }, 5);
    }

    /**
     * Reorder footer items.
     */
    public function reorderFooterItems(array $sortedData)
    {
        return DB::transaction(function () use ($sortedData) {
            foreach ($sortedData as $itemData) {
                FooterItem::where('id', $itemData['id'])->update([
                    'sort' => $itemData['sort'],
                ]);
            }
        }, 5);
    }

    /**
     * Get footer with items, optionally filtered by type.
     */
    public function getFooterWithItems(string $slug, ?string $type = null)
    {
        return DB::transaction(function () use ($slug, $type) {
            $query = Footer::where('slug', $slug)
                ->where('active', true)
                ->with(['footerItems' => function ($query) use ($type) {
                    $query->where('active', true)
                        ->when($type, function ($q) use ($type) {
                            return $q->where('type', $type);
                        })
                        ->orderBy('sort', 'asc');
                }]);

            return $query->first();
        }, 5);
    }

    /**
     * Toggle footer item active status.
     */
    public function toggleFooterItemStatus(FooterItem $item)
    {
        return DB::transaction(function () use ($item) {
            $item->update(['active' => ! $item->active]);

            return $item->fresh();
        }, 5);
    }
}
