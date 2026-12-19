<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SearchService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SearchOnRecordsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array', 'search.enable_cache' => false]);
        DB::purge('sqlite');
        Cache::flush();
        foreach (config('search.searchable_tables') as $type => $table) {
            $columns = array_merge([$table['file']], $table['names'] ?? [], [$table['identity'] ?? null, $table['gender'] ?? null, $table['birth_date'] ?? null], array_values($table['filters']));
            if ($type === 'main_records') {
                $columns = array_merge($columns, array_values(config('search.guardian_filters')), ['data_phone_number', 'data_alt_phone_number', 'data_current_address']);
            }
            if ($type === 'deceased') {
                foreach (['father', 'mother'] as $parent) {
                    foreach (['id', 'first_name', 'second_name', 'third_name', 'last_name', 'death_date', 'death_reason'] as $field) {
                        $columns[] = $parent.'_'.$field;
                    }
                }
            }
            Schema::create($table['table'], function ($schema) use ($columns) {
                $schema->id();
                foreach (array_unique(array_filter($columns)) as $column) {
                    $schema->string($column)->nullable();
                }
            });
        }
        $lookups = [
            \App\Models\GeneralCategory::class => 'description',
            \App\Models\City::class => 'city',
            \App\Models\RequestStatus::class => 'description',
            \App\Models\CategoryOfRelation::class => 'attribute',
            \App\Models\CI_PERSONAL_CD::class => 'CI_PERSONAL_CD',
            \App\Models\AcademicDegree::class => 'description',
            \App\Models\HealthStatus::class => 'description',
            \App\Models\Employment::class => 'description',
            \App\Models\DeathReason::class => 'description',
        ];
        foreach ($lookups as $model => $label) {
            $table = (new $model)->getTable();
            Schema::create($table, function ($schema) use ($label) {
                $schema->id();
                $schema->string($label);
            });
            DB::table($table)->insert(['id' => 1, $label => $model === \App\Models\RequestStatus::class ? 'مقبول' : 'اختبار']);
        }
        DB::table('request_status')->insert(['id' => 2, 'description' => 'مرفوض']);
        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('role');
            $table->timestamps();
        });
        foreach (['permissions', 'roles'] as $name) {
            Schema::create($name, function ($table) {
                $table->id();
                $table->string('name');
                $table->string('guard_name');
                $table->timestamps();
            });
        }
        foreach (['model_has_permissions' => 'permission_id', 'model_has_roles' => 'role_id'] as $name => $key) {
            Schema::create($name, function ($table) use ($key) {
                $table->unsignedBigInteger($key);
                $table->string('model_type');
                $table->unsignedBigInteger('model_id');
            });
        }
        Schema::create('role_has_permissions', function ($table) {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function guardian(array $values = []): int
    {
        return DB::table('data')->insertGetId(array_merge([
            'file_id_number' => '1001', 'data_id_number' => '123456789',
            'data_first_name' => 'أحمد', 'data_father_name' => 'محمد', 'data_grand_father_name' => 'علي', 'data_family_name' => 'سالم',
            'data_gender' => 1, 'data_birth_date' => '1990-01-01', 'data_phone_number' => '0591234567',
            'data_alt_phone_number' => '+972 59-7654321', 'data_request_status' => 1,
            'data_section_id' => 1, 'data_city' => 1, 'data_health_status' => 1,
        ], $values));
    }

    private function family(): void
    {
        DB::table('re_people')->insert(['registration_id' => '1001', 'person_id' => '333333333', 'first_name' => 'ليلى', 'second_name' => 'محمد', 'last_name' => 'سالم', 'person_gender' => 2, 'person_health_status' => 1, 'person_birth_date' => '2015-01-01']);
        DB::table('dead_people')->insert([
            're_file_id' => '1001', 'father_id' => '444444444', 'father_first_name' => 'محمود', 'father_last_name' => 'سالم', 'father_death_date' => '2020-03-01',
            'mother_id' => '555555555', 'mother_first_name' => 'فاطمة', 'mother_last_name' => 'عوض', 'mother_death_date' => '2024-04-01',
        ]);
    }

    private function search(array $filters, int $perPage = 25): array
    {
        return app(SearchService::class)->smartSearch(array_merge(['search_type' => 'all'], $filters), $perPage);
    }

    private function admin(bool $allowed = true): User
    {
        $user = User::create(['name' => 'Search test', 'role' => 'admin']);
        if ($allowed) {
            $user->givePermissionTo(Permission::findOrCreate('عرض البيانات المدخلة', 'web'));
        }
        $this->actingAs($user);
        return $user;
    }

    public function test_all_types_have_real_total_and_global_pagination(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->guardian(['file_id_number' => (string) (1000 + $i), 'data_id_number' => (string) (100000000 + $i)]);
        }
        $this->family();
        $first = $this->search(['request_status_id' => 1]);
        $second = $this->search(['request_status_id' => 1, 'page' => 2]);
        $this->assertSame(33, $first['total_count']);
        $this->assertCount(25, $first['data']);
        $this->assertCount(8, $second['data']);
        $keys = fn ($result) => array_map(fn ($row) => $row['type'].':'.$row['id'].':'.$row['deceased_parent'], $result['data']);
        $this->assertSame([], array_values(array_intersect($keys($first), $keys($second))));
        $this->assertCount(33, $this->search(['request_status_id' => 1], 50)['data']);
    }

    public function test_name_search_requires_every_word_and_orders_exact_match_first(): void
    {
        $exact = $this->guardian(['data_first_name' => 'أحمد', 'data_father_name' => null, 'data_grand_father_name' => null, 'data_family_name' => 'سالم']);
        $this->guardian(['file_id_number' => '1002']);
        $this->guardian(['file_id_number' => '1003', 'data_family_name' => 'مختلف']);
        $result = $this->search(['search_text' => 'احمد سالم']);
        $this->assertSame(2, $result['total_count']);
        $this->assertSame($exact, $result['data'][0]['id']);
    }

    public function test_primary_and_alternate_phone_formats_include_related_people(): void
    {
        $this->guardian();
        $this->family();
        foreach (['0591234567', '+970 59-1234567', '٠٠٩٧٢٥٩١٢٣٤٥٦٧', '۰۵۹۱۲۳۴۵۶۷', '1234'] as $phone) {
            $result = $this->search(['phone_number' => $phone]);
            $this->assertSame(4, $result['total_count'], $phone);
        }
        $alternate = $this->search(['search_text' => '0597654321']);
        $this->assertSame(4, $alternate['total_count']);
        $member = collect($alternate['data'])->firstWhere('type', 'family_member');
        $this->assertSame('جوال المعيل', $member['phone_label']);
        $this->assertSame('0591234567', $member['phone']);
    }

    public function test_numeric_exact_match_precedes_newer_partial_matches(): void
    {
        $id = $this->guardian();
        $this->guardian(['file_id_number' => '1002', 'data_id_number' => '01234567890', 'data_phone_number' => null, 'data_alt_phone_number' => null]);
        $rows = $this->search(['search_text' => '123456789'])['data'];
        $this->assertCount(2, $rows);
        $this->assertSame($id, $rows[0]['id']);
    }

    public function test_filters_apply_to_correct_fields_and_do_not_force_accepted(): void
    {
        $this->guardian(['data_request_status' => 2, 'data_section_id' => 7, 'data_employment_status_breadwinner' => 3]);
        $this->family();
        $this->assertSame(1, $this->search(['search_type' => 'main_records', 'section_id' => 7, 'employment_status_id' => 3, 'gender' => 'male', 'request_status_id' => 2])['total_count']);
        $this->assertSame(0, $this->search(['section_id' => 8])['total_count']);
        $this->assertSame(4, $this->search(['section_id' => 7, 'request_status_id' => 2])['total_count']);
        $this->assertSame(0, $this->search(['request_status_id' => 1])['total_count']);
        $this->assertSame(1, $this->search(['search_type' => 'family_members', 'gender' => 'female', 'health_status_id' => 1])['total_count']);
        $this->assertSame(0, $this->search(['search_type' => 'family_members', 'health_status_id' => 2])['total_count']);
    }

    public function test_deceased_search_matches_one_parent_and_correct_dates(): void
    {
        $id = $this->guardian();
        $this->family();
        foreach (['identity_number' => '555555555', 'search_text' => 'فاطمة عوض'] as $key => $value) {
            $result = $this->search(['search_type' => 'deceased', $key => $value]);
            $this->assertSame(1, $result['total_count']);
            $this->assertSame('mother', $result['data'][0]['deceased_parent']);
            $this->assertSame('555555555', $result['data'][0]['identity_number']);
            $this->assertSame(route('admin.records.management.show', $id), $result['data'][0]['view_url']);
        }
        $death = $this->search(['death_date_from' => '2024-01-01']);
        $this->assertSame(1, $death['total_count']);
        $this->assertSame('mother', $death['data'][0]['deceased_parent']);
        $this->assertSame(1, $this->search(['birth_date_from' => '2010-01-01'])['total_count']);
    }

    public function test_cached_results_are_invalidated_without_flushing_other_cache(): void
    {
        config(['search.enable_cache' => true]);
        $this->guardian();
        Cache::put('unrelated', 'keep', 100);
        $this->assertFalse($this->search(['file_id' => '1001'])['cached']);
        DB::table('data')->where('file_id_number', '1001')->update(['data_first_name' => 'جديد']);
        $this->assertTrue($this->search(['file_id' => '1001'])['cached']);
        app(SearchService::class)->clearSearchCache();
        $fresh = $this->search(['file_id' => '1001']);
        $this->assertFalse($fresh['cached']);
        $this->assertStringStartsWith('جديد', $fresh['data'][0]['full_name']);
        $this->assertSame('keep', Cache::get('unrelated'));
    }

    public function test_statistics_count_parents_individually_and_missing_parents_are_not_results(): void
    {
        $this->guardian();
        $this->family();
        DB::table('dead_people')->insert(['re_file_id' => '9999']);
        $stats = app(SearchService::class)->getSearchStatistics();
        $this->assertSame(2, $stats['deceased_records']);
        $this->assertSame(4, $stats['total_records']);
    }

    public function test_search_endpoints_require_records_permission(): void
    {
        $this->admin(false);
        foreach (['search.records.index', 'search.records.modal', 'search.stats', 'search.suggestions', 'profile.search'] as $route) {
            $this->getJson(route($route))->assertForbidden();
        }
        $this->postJson(route('search.records'), ['search_type' => 'all', 'search_text' => 'احمد'])->assertForbidden();
        $this->postJson(route('search.clear.cache'))->assertForbidden();
    }

    public function test_authorized_single_type_response_and_validation(): void
    {
        $this->admin();
        $this->guardian();
        $this->postJson(route('search.records'), ['search_type' => 'main_records', 'phone_number' => '0591234567'])
            ->assertOk()->assertJsonPath('data.total_count', 1)->assertJsonCount(1, 'data.data');
        foreach ([
            ['search_type' => 'all'],
            ['search_type' => 'all', 'phone_number' => '12'],
            ['search_type' => 'all', 'search_text' => 'أ'],
            ['search_type' => 'deceased', 'birth_date_from' => '2000-01-01'],
            ['search_type' => 'family_members', 'employment_status_id' => 1],
            ['search_type' => 'all', 'birth_date_from' => '2024-01-01', 'birth_date_to' => '2020-01-01'],
        ] as $input) {
            $this->postJson(route('search.records'), $input)->assertUnprocessable();
        }
        $this->getJson(route('search.suggestions', ['q' => 'احمد', 'limit' => 100000]))->assertUnprocessable();
    }

    public function test_search_form_defaults_to_all_statuses(): void
    {
        $this->admin();
        $response = $this->get(route('search.records.modal'))->assertOk()
            ->assertSee('data-record-search', false)
            ->assertSee('name="phone_number"', false)
            ->assertSee('name="death_date_from"', false);
        $html = new \DOMDocument();
        @$html->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        $xpath = new \DOMXPath($html);
        $selected = $xpath->query('//select[@name="request_status_id"]/option[@selected]');
        $this->assertSame(0, $selected->length);
        $this->assertSame('', $xpath->query('//select[@name="request_status_id"]/option')->item(0)->getAttribute('value'));
    }

    public function test_quick_search_uses_all_statuses_and_shared_matching(): void
    {
        $this->admin();
        $id = $this->guardian(['data_request_status' => 2]);
        $this->family();
        $response = $this->getJson(route('profile.search', ['query' => '0591234567']))->assertOk()
            ->assertJsonPath('total', 4)->assertJsonCount(4, 'data');
        $this->assertSame(['مرفوض'], array_values(array_unique(array_column($response->json('data'), 'request_status_name'))));
        $response->assertJsonPath('data.0.view_url', route('admin.records.management.show', $id));
        $this->assertStringContainsString('request_status_id=', $response->json('all_results_url'));
        $this->postJson(route('search.records'), ['search_type' => 'all', 'phone_number' => '0591234567'])
            ->assertOk()->assertJsonPath('data.total_count', 4);
        $this->postJson(route('search.records'), ['search_type' => 'all', 'phone_number' => '0591234567', 'request_status_id' => 1])
            ->assertOk()->assertJsonPath('data.total_count', 0);
        $this->getJson(route('profile.search', ['query' => '555555555']))->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.deceased_parent', 'mother');
        $this->getJson(route('profile.search', ['query' => 'احمد غائب']))->assertOk()->assertJsonPath('total', 0);
        foreach (['', 'أ', '%%%', str_repeat('x', 256)] as $query) {
            $this->getJson(route('profile.search', ['query' => $query]))->assertUnprocessable();
        }
    }

    public function test_quick_search_reports_real_total_and_shares_cache_invalidation(): void
    {
        $this->admin();
        config(['search.enable_cache' => true]);
        foreach (range(1, 12) as $index) $this->guardian(['file_id_number' => (string) (1000 + $index)]);
        $url = route('profile.search', ['query' => '0591234567']);
        $this->getJson($url)->assertOk()->assertJsonPath('total', 12)->assertJsonCount(10, 'data')->assertJsonPath('cached', false);
        $this->getJson($url)->assertOk()->assertJsonPath('cached', true);
        $this->postJson(route('search.clear.cache'))->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('cached', false);
    }

    public function test_partial_compound_name_matches_all_words_without_one_word_noise(): void
    {
        $id = $this->guardian(['data_first_name' => 'محمد', 'data_father_name' => 'عبد الناصر', 'data_grand_father_name' => 'رفيق', 'data_family_name' => 'سالم', 'data_request_status' => 2]);
        $this->guardian(['file_id_number' => '1002', 'data_first_name' => 'محمد', 'data_family_name' => 'مختلف']);
        foreach (['محمد عبد سالم', 'محمد عبد الناصر سالم', 'محمد عبدالناصر سالم'] as $name) {
            $result = $this->search(['search_text' => $name]);
            $this->assertSame(1, $result['total_count']);
            $this->assertSame($id, $result['data'][0]['id']);
        }
    }

    public function test_arabic_normalization_handles_diacritics_and_compound_names(): void
    {
        $this->guardian(['data_first_name' => 'مُحَمَّد', 'data_father_name' => 'عبد الله', 'data_family_name' => 'عيسى']);
        $this->assertSame(1, $this->search(['search_text' => 'محمد عبدالله علي عيسي'])['total_count']);
    }

    public function test_missing_guardian_does_not_leak_unrelated_phone_matches(): void
    {
        $this->guardian();
        DB::table('re_people')->insert(['registration_id' => '9999', 'person_id' => '222222222', 'first_name' => 'يتيم']);
        $this->assertSame(0, $this->search(['search_type' => 'family_members', 'phone_number' => '0591234567'])['total_count']);
        $orphaned = $this->search(['search_text' => '222222222']);
        $this->assertSame(1, $orphaned['total_count']);
        $this->assertNull($orphaned['data'][0]['view_url']);
    }

    public function test_literal_wildcards_do_not_match_every_record(): void
    {
        $this->guardian();
        $this->assertSame(0, $this->search(['file_id' => '%'])['total_count']);
        $this->assertSame(0, $this->search(['identity_number' => '_'])['total_count']);
    }

    public function test_suggestions_respect_filters_and_bound_the_result(): void
    {
        $this->admin();
        $this->guardian();
        $this->getJson(route('search.suggestions', ['q' => 'احمد', 'section_id' => 99, 'limit' => 8]))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(route('search.suggestions', ['q' => '0591234567', 'limit' => 8]))->assertOk()->assertJsonPath('data.0', '0591234567');
    }
}
