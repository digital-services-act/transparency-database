<?php

namespace Tests\Feature\Http\Controllers;

use App\Http\Controllers\DataDownloadController;
use App\Models\DayArchive;
use App\Models\DownloadEvent;
use App\Models\Platform;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class DataDownloadControllerTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFullySeededDatabase();
        // Sign in as admin to ensure we have access to all functionality
        $this->signInAsAdmin();
    }

    public function test_can_view_day_archive_index_page()
    {
        $response = $this->get('/explore-data/download');
        $response->assertStatus(200);
        $response->assertViewIs('explore-data.download');
        $response->assertViewHas(['dayarchives', 'options', 'platform']);
    }

    public function test_can_view_day_archive_index_page_with_platform_uuid()
    {
        $platform = Platform::factory()->create();
        $response = $this->get('/explore-data/download/?uuid='.$platform->uuid);
        $response->assertStatus(200);
        $response->assertViewIs('explore-data.download');
    }

    public function test_day_archive_index_renders_ecl_v5_datepickers(): void
    {
        $response = $this->get('/explore-data/download');

        $response->assertStatus(200);
        $response->assertSee('placeholder="DD-MM-YYYY"', false);
        $response->assertSee('data-ecl-auto-init="Datepicker"', false);
        $response->assertSee('<duet-date-picker', false);
        $response->assertDontSee('Pikaday', false);
        $response->assertDontSee('moment(', false);
        $response->assertDontSee('form.submit()', false);
    }

    public function test_day_archive_index_rejects_invalid_date_filters(): void
    {
        $response = $this->from('/explore-data/download')
            ->get('/explore-data/download?from_date=2026/07/08&to_date=07/08/2026');

        $response->assertRedirect('/explore-data/download');
        $response->assertSessionHasErrors(['from_date', 'to_date']);
    }

    public function test_day_archive_index_accepts_ecl_v5_iso_date_filters(): void
    {
        $response = $this->get('/explore-data/download?from_date=2026-07-08&to_date=2026-07-09');

        $response->assertOk();
        $response->assertSessionDoesntHaveErrors(['from_date', 'to_date']);
    }

    public function test_day_archive_index_filters_to_completed_global_archives_in_the_selected_date_range(): void
    {
        $platform = Platform::factory()->create();

        DayArchive::factory()->completed()->global()->create(['date' => '2026-09-20']);
        DayArchive::factory()->create(['date' => '2026-09-21']);
        DayArchive::factory()->completed()->global()->create(['date' => '2026-09-22']);
        DayArchive::factory()->completed()->global()->create(['date' => '2026-09-23']);
        DayArchive::factory()->completed()->global()->create(['date' => '2026-09-25']);
        DayArchive::factory()->completed()->forPlatform($platform)->create(['date' => '2026-09-22']);

        $response = $this->get('/explore-data/download?from_date=2026-09-22&to_date=2026-09-23');

        $response->assertOk();
        $response->assertSee('2026-09-22', false);
        $response->assertSee('2026-09-23', false);
        $response->assertDontSee('2026-09-20', false);
        $response->assertDontSee('2026-09-21', false);
        $response->assertDontSee('2026-09-25', false);
    }

    public function test_day_archive_index_keeps_submitted_dates_in_the_datepickers(): void
    {
        $response = $this->get('/explore-data/download?from_date=2026-07-08&to_date=2026-07-09');

        $response->assertOk();
        $response->assertSee('data-value="2026-07-08"', false);
        $response->assertSee('data-value="2026-07-09"', false);
        $response->assertSee('value="2026-07-08"', false);
        $response->assertSee('value="2026-07-09"', false);
    }

    public function test_day_archive_table_links_to_internal_download_route(): void
    {
        $dayArchive = DayArchive::factory()->completed()->global()->create([
            'url' => 'https://example.com/bucket/archive-2024-01-01-full.zip',
            'urllight' => 'https://example.com/bucket/archive-2024-01-01-light.zip',
            'sha1url' => 'https://example.com/bucket/archive-2024-01-01-full.zip.sha1',
            'sha1urllight' => 'https://example.com/bucket/archive-2024-01-01-light.zip.sha1',
            'parquet_url' => 'https://example.com/bucket/sor-global-2024-01-01-full.parquet',
            'parquet_sha1_url' => 'https://example.com/bucket/sor-global-2024-01-01-full.parquet.sha1',
        ]);

        $response = $this->get('/explore-data/download');

        $response->assertStatus(200);
        $response->assertSee(route('dayarchive.download', ['dayArchive' => $dayArchive->id, 'type' => 'full']), false);
        $response->assertSee(route('dayarchive.download', ['dayArchive' => $dayArchive->id, 'type' => 'light']), false);
        $response->assertSee(route('dayarchive.download', ['dayArchive' => $dayArchive->id, 'type' => 'sha1']), false);
        $response->assertSee(route('dayarchive.download', ['dayArchive' => $dayArchive->id, 'type' => 'sha1light']), false);
        $response->assertSee(route('dayarchive.download.parquet', ['dayArchive' => $dayArchive->id]), false);
        $response->assertSee(route('dayarchive.download.parquet.sha1', ['dayArchive' => $dayArchive->id]), false);
        $response->assertDontSee('https://example.com/bucket/archive-2024-01-01-full.zip', false);
        $response->assertDontSee('https://example.com/bucket/archive-2024-01-01-light.zip', false);
    }

    public function test_admin_table_shows_parquet_counts_links_and_size_in_existing_columns_for_global_archives_only(): void
    {
        $globalArchive = DayArchive::factory()->completed()->global()->create([
            'date' => '2026-06-01',
            'total' => 1234,
            'total_parquet' => 1230,
            'parquet_size' => 1234567,
            'parquet_url' => 'https://example.com/bucket/sor-global-2026-06-01-full.parquet',
            'parquet_sha1_url' => 'https://example.com/bucket/sor-global-2026-06-01-full.parquet.sha1',
        ]);
        $platform = Platform::factory()->create();
        $platformArchive = DayArchive::factory()->completed()->forPlatform($platform)->create([
            'date' => '2026-06-02',
            'total' => 987,
            'total_parquet' => 888,
            'parquet_size' => 1234567,
            'parquet_url' => 'https://example.com/bucket/sor-platform-2026-06-02-full.parquet',
            'parquet_sha1_url' => 'https://example.com/bucket/sor-platform-2026-06-02-full.parquet.sha1',
        ]);

        $response = $this->get('/explore-data/download');

        $response->assertOk();
        $response->assertSee('<div class="ecl-table-responsive">', false);
        $response->assertDontSee('<th class="ecl-table__header" scope="col">Parquet</th>', false);
        $response->assertSee(route('dayarchive.download.parquet', ['dayArchive' => $globalArchive->id]), false);
        $response->assertSee(route('dayarchive.download.parquet.sha1', ['dayArchive' => $globalArchive->id]), false);
        $response->assertSeeInOrder([
            'data-ecl-table-header="Full"',
            route('dayarchive.download', ['dayArchive' => $globalArchive->id, 'type' => 'full']),
            route('dayarchive.download', ['dayArchive' => $globalArchive->id, 'type' => 'sha1']),
            route('dayarchive.download.parquet', ['dayArchive' => $globalArchive->id]),
            route('dayarchive.download.parquet.sha1', ['dayArchive' => $globalArchive->id]),
            '</td>',
            'data-ecl-table-header="Size"',
            'parquet:&nbsp;1.18 MB',
        ], false);
        $response->assertSee('1&nbsp;234', false);
        $response->assertSee('1&nbsp;230', false);
        $response->assertDontSee(route('dayarchive.download.parquet', ['dayArchive' => $platformArchive->id]), false);
        $response->assertDontSee('888', false);
    }

    public function test_non_admin_does_not_see_parquet_counts_links_or_size(): void
    {
        $this->actingAs(User::factory()->create());
        $dayArchive = DayArchive::factory()->completed()->global()->create([
            'date' => '2026-06-01',
            'total' => 510,
            'total_parquet' => 499,
            'parquet_size' => 1234567,
            'parquet_url' => 'https://example.com/bucket/sor-global-2026-06-01-full.parquet',
            'parquet_sha1_url' => 'https://example.com/bucket/sor-global-2026-06-01-full.parquet.sha1',
        ]);

        $response = $this->get('/explore-data/download');

        $response->assertOk();
        $response->assertDontSee('<th class="ecl-table__header" scope="col">Parquet</th>', false);
        $response->assertDontSee(route('dayarchive.download.parquet', ['dayArchive' => $dayArchive->id]), false);
        $response->assertDontSee(route('dayarchive.download.parquet.sha1', ['dayArchive' => $dayArchive->id]), false);
        $response->assertDontSee('parquet:&nbsp;1.18 MB', false);
        $response->assertDontSee('499', false);
        $response->assertSee('510', false);
    }

    public function test_file_download_routes_use_elevated_web_rate_limit_without_consuming_general_web_bucket(): void
    {
        Storage::fake('s3ds');
        Storage::disk('s3ds')->put('aggregates-2026-06-01.csv', 'platform_id,count');

        $dayArchive = DayArchive::factory()->completed()->global()->create([
            'date' => '2026-06-01',
            'url' => 'https://example.com/bucket/sor-global-2026-06-01-full.zip',
            'sha1url' => 'https://example.com/bucket/sor-global-2026-06-01-full.zip.sha1',
            'parquet_url' => 'https://example.com/bucket/sor-global-2026-06-01-full.parquet',
            'parquet_sha1_url' => 'https://example.com/bucket/sor-global-2026-06-01-full.parquet.sha1',
        ]);

        $downloadRoutes = [
            route('aggregates.download', ['date' => '2026-06-01', 'ext' => 'csv']),
            route('dayarchive.download', ['dayArchive' => $dayArchive->id, 'type' => 'full']),
            route('dayarchive.download.filename', [
                'platformSlug' => 'global',
                'date' => '2026-06-01',
                'version' => 'full',
            ]),
            route('dayarchive.download.filename.sha1', [
                'platformSlug' => 'global',
                'date' => '2026-06-01',
                'version' => 'full',
            ]),
            route('dayarchive.download.parquet', ['dayArchive' => $dayArchive->id]),
            route('dayarchive.download.parquet.sha1', ['dayArchive' => $dayArchive->id]),
        ];

        foreach ($downloadRoutes as $downloadRoute) {
            $this->get($downloadRoute)
                ->assertRedirect()
                ->assertHeader('X-RateLimit-Limit', '200');
        }

        $this->get(route('dayarchive.index'))
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', '50')
            ->assertHeader('X-RateLimit-Remaining', '49');
    }

    public function test_download_redirects_to_presigned_url_for_full_type(): void
    {
        Storage::fake('s3ds');

        $dayArchive = DayArchive::factory()->completed()->create([
            'url' => 'https://example.com/bucket/archive-2024-01-01-full.zip',
        ]);

        $response = $this->get(route('dayarchive.download', [
            'dayArchive' => $dayArchive->id,
            'type' => 'full',
        ]));

        $response->assertRedirect();
    }

    public function test_successful_archive_download_records_privacy_minimal_activity(): void
    {
        Storage::fake('s3ds');

        $dayArchive = DayArchive::factory()->completed()->global()->create([
            'date' => '2026-06-01',
            'url' => 'https://example.com/bucket/sor-global-2026-06-01-full.zip',
        ]);

        $this->get(route('dayarchive.download', [
            'dayArchive' => $dayArchive->id,
            'type' => 'full',
        ]))->assertRedirect();

        $event = DownloadEvent::query()->sole();

        $this->assertSame($dayArchive->id, $event->day_archive_id);
        $this->assertNull($event->platform_id);
        $this->assertSame('2026-06-01', $event->archive_date->format('Y-m-d'));
        $this->assertSame('archive', $event->download_kind);
        $this->assertSame('full', $event->file_type);
        $this->assertSame('sor-global-2026-06-01-full.zip', $event->filename);
        $this->assertSame('dayarchive.download', $event->route_name);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $event->session_hash);

        $columns = Schema::getColumnListing('download_events');
        $this->assertNotContains('ip_address', $columns);
        $this->assertNotContains('user_agent', $columns);
        $this->assertNotContains('referer', $columns);
    }

    public function test_checksum_download_records_checksum_activity(): void
    {
        Storage::fake('s3ds');

        $dayArchive = DayArchive::factory()->completed()->global()->create([
            'date' => '2026-06-01',
            'sha1url' => 'https://example.com/bucket/sor-global-2026-06-01-full.zip.sha1',
        ]);

        $this->get(route('dayarchive.download.filename.sha1', [
            'platformSlug' => 'global',
            'date' => '2026-06-01',
            'version' => 'full',
        ]))->assertRedirect();

        $this->assertDatabaseHas('download_events', [
            'day_archive_id' => $dayArchive->id,
            'download_kind' => 'checksum',
            'file_type' => 'sha1',
            'filename' => 'sor-global-2026-06-01-full.zip.sha1',
            'route_name' => 'dayarchive.download.filename.sha1',
        ]);
    }

    public function test_multiple_downloads_in_one_session_share_a_session_hash(): void
    {
        Storage::fake('s3ds');

        $dayArchive = DayArchive::factory()->completed()->global()->create([
            'url' => 'https://example.com/bucket/archive-full.zip',
            'urllight' => 'https://example.com/bucket/archive-light.zip',
        ]);

        $this->withSession(['download_activity_id' => 'same-browser-session']);
        $this->get(route('dayarchive.download', [
            'dayArchive' => $dayArchive->id,
            'type' => 'full',
        ]))->assertRedirect();

        $this->withSession(['download_activity_id' => 'same-browser-session']);
        $this->get(route('dayarchive.download', [
            'dayArchive' => $dayArchive->id,
            'type' => 'light',
        ]))->assertRedirect();

        $sessionHashes = DownloadEvent::query()->pluck('session_hash');

        $this->assertCount(2, $sessionHashes);
        $this->assertNotNull($sessionHashes[0]);
        $this->assertSame($sessionHashes[0], $sessionHashes[1]);
    }

    public function test_download_redirects_to_presigned_url_for_light_type(): void
    {
        Storage::fake('s3ds');

        $dayArchive = DayArchive::factory()->completed()->create([
            'urllight' => 'https://example.com/bucket/archive-2024-01-01-light.zip',
        ]);

        $response = $this->get(route('dayarchive.download', [
            'dayArchive' => $dayArchive->id,
            'type' => 'light',
        ]));

        $response->assertRedirect();
    }

    public function test_download_redirects_to_presigned_url_for_sha1_type(): void
    {
        Storage::fake('s3ds');

        $dayArchive = DayArchive::factory()->completed()->create([
            'sha1url' => 'https://example.com/bucket/archive-2024-01-01-full.zip.sha1',
        ]);

        $response = $this->get(route('dayarchive.download', [
            'dayArchive' => $dayArchive->id,
            'type' => 'sha1',
        ]));

        $response->assertRedirect();
    }

    public function test_download_redirects_to_presigned_url_for_sha1light_type(): void
    {
        Storage::fake('s3ds');

        $dayArchive = DayArchive::factory()->completed()->create([
            'sha1urllight' => 'https://example.com/bucket/archive-2024-01-01-light.zip.sha1',
        ]);

        $response = $this->get(route('dayarchive.download', [
            'dayArchive' => $dayArchive->id,
            'type' => 'sha1light',
        ]));

        $response->assertRedirect();
    }

    public function test_parquet_download_routes_are_available_to_non_admins_and_track_checksums(): void
    {
        Storage::fake('s3ds');
        $this->actingAs(User::factory()->create());
        $dayArchive = DayArchive::factory()->completed()->global()->create([
            'date' => '2026-06-01',
            'parquet_url' => 'https://example.com/bucket/sor-global-2026-06-01-full.parquet',
            'parquet_sha1_url' => 'https://example.com/bucket/sor-global-2026-06-01-full.parquet.sha1',
        ]);

        $this->get(route('dayarchive.download.parquet', ['dayArchive' => $dayArchive->id]))
            ->assertRedirect();
        $this->get(route('dayarchive.download.parquet.sha1', ['dayArchive' => $dayArchive->id]))
            ->assertRedirect();

        $this->assertDatabaseHas('download_events', [
            'day_archive_id' => $dayArchive->id,
            'download_kind' => 'checksum',
            'file_type' => 'parquet_sha1',
            'filename' => 'sor-global-2026-06-01-full.parquet.sha1',
            'route_name' => 'dayarchive.download.parquet.sha1',
        ]);
    }

    public function test_download_redirects_directly_for_legacy_amazonaws_url(): void
    {
        $legacyUrl = 'https://dsa-transparency-database.s3.amazonaws.com/archive-2024-01-01-full.zip';
        $dayArchive = DayArchive::factory()->completed()->create([
            'url' => $legacyUrl,
        ]);

        $response = $this->get(route('dayarchive.download', [
            'dayArchive' => $dayArchive->id,
            'type' => 'full',
        ]));

        $response->assertRedirect($legacyUrl);
    }

    public function test_can_download_global_full_archive_by_deterministic_filename(): void
    {
        Storage::fake('s3ds');

        DayArchive::factory()->completed()->global()->create([
            'date' => '2026-06-01',
            'url' => 'https://example.com/bucket/sor-global-2026-06-01-full.zip',
        ]);

        $response = $this->get(route('dayarchive.download.filename', [
            'platformSlug' => 'global',
            'date' => '2026-06-01',
            'version' => 'full',
        ]));

        $response->assertRedirect();
    }

    public function test_can_download_global_sha1_archive_by_deterministic_filename(): void
    {
        Storage::fake('s3ds');

        DayArchive::factory()->completed()->global()->create([
            'date' => '2026-06-01',
            'sha1url' => 'https://example.com/bucket/sor-global-2026-06-01-full.zip.sha1',
        ]);

        $response = $this->get(route('dayarchive.download.filename.sha1', [
            'platformSlug' => 'global',
            'date' => '2026-06-01',
            'version' => 'full',
        ]));

        $response->assertRedirect();
    }

    public function test_can_download_platform_light_archive_by_deterministic_filename(): void
    {
        Storage::fake('s3ds');

        $platform = Platform::factory()->create([
            'name' => 'Example Platform',
        ]);

        DayArchive::factory()->completed()->forPlatform($platform)->create([
            'date' => '2026-06-01',
            'urllight' => 'https://example.com/bucket/sor-example-platform-2026-06-01-light.zip',
        ]);

        $response = $this->get(route('dayarchive.download.filename', [
            'platformSlug' => 'example-platform',
            'date' => '2026-06-01',
            'version' => 'light',
        ]));

        $response->assertRedirect();
    }

    public function test_deterministic_archive_download_returns_404_for_missing_completed_archive(): void
    {
        DayArchive::factory()->global()->create([
            'date' => '2026-06-01',
            'url' => 'https://example.com/bucket/sor-global-2026-06-01-full.zip',
            'completed_at' => null,
        ]);

        $response = $this->get(route('dayarchive.download.filename', [
            'platformSlug' => 'global',
            'date' => '2026-06-01',
            'version' => 'full',
        ]));

        $response->assertNotFound();
    }

    public function test_deterministic_archive_download_returns_404_for_unknown_platform_slug(): void
    {
        $response = $this->get(route('dayarchive.download.filename', [
            'platformSlug' => 'unknown-platform',
            'date' => '2026-06-01',
            'version' => 'full',
        ]));

        $response->assertNotFound();
    }

    public function test_deterministic_archive_lookup_rejects_invalid_date_format(): void
    {
        $this->expectException(NotFoundHttpException::class);

        app(DataDownloadController::class)->archiveByFilename('global', '2026-6-01', 'full');
    }

    public function test_deterministic_archive_download_returns_404_for_invalid_version(): void
    {
        $response = $this->get('/explore-data/download/sor-global-2026-06-01-medium.zip');

        $response->assertNotFound();
    }

    public function test_download_returns_404_for_invalid_type(): void
    {
        $dayArchive = DayArchive::factory()->completed()->create();

        $response = $this->get(route('dayarchive.download', [
            'dayArchive' => $dayArchive->id,
            'type' => 'invalid',
        ]));

        $response->assertNotFound();
        $this->assertDatabaseCount('download_events', 0);
    }

    public function test_download_returns_404_for_nonexistent_archive(): void
    {
        $response = $this->get(route('dayarchive.download', [
            'dayArchive' => 99999,
            'type' => 'full',
        ]));

        $response->assertNotFound();
    }

    public function test_download_returns_404_when_url_is_empty(): void
    {
        $dayArchive = DayArchive::factory()->completed()->create([
            'url' => null,
        ]);

        $response = $this->get(route('dayarchive.download', [
            'dayArchive' => $dayArchive->id,
            'type' => 'full',
        ]));

        $response->assertNotFound();
    }

    public function test_download_returns_404_when_urllight_is_empty_string(): void
    {
        $dayArchive = DayArchive::factory()->completed()->create([
            'urllight' => '',
        ]);

        $response = $this->get(route('dayarchive.download', [
            'dayArchive' => $dayArchive->id,
            'type' => 'light',
        ]));

        $response->assertNotFound();
    }

    public function test_download_returns_404_when_sha1url_is_empty_string(): void
    {
        $dayArchive = DayArchive::factory()->completed()->create([
            'sha1url' => '',
        ]);

        $response = $this->get(route('dayarchive.download', [
            'dayArchive' => $dayArchive->id,
            'type' => 'sha1',
        ]));

        $response->assertNotFound();
    }

    public function test_download_returns_404_when_sha1urllight_is_empty_string(): void
    {
        $dayArchive = DayArchive::factory()->completed()->create([
            'sha1urllight' => '',
        ]);

        $response = $this->get(route('dayarchive.download', [
            'dayArchive' => $dayArchive->id,
            'type' => 'sha1light',
        ]));

        $response->assertNotFound();
    }

    public function test_aggregates_download_redirects_to_presigned_url_for_csv(): void
    {
        Storage::fake('s3ds');
        Storage::disk('s3ds')->put('aggregates-2026-06-01.csv', 'platform_id,count');

        $response = $this->get(route('aggregates.download', [
            'date' => '2026-06-01',
            'ext' => 'csv',
        ]));

        $response->assertRedirect();

        $this->assertDatabaseHas('download_events', [
            'day_archive_id' => null,
            'platform_id' => null,
            'archive_date' => '2026-06-01',
            'download_kind' => 'aggregate',
            'file_type' => 'csv',
            'filename' => 'aggregates-2026-06-01.csv',
            'route_name' => 'aggregates.download',
        ]);
    }

    public function test_aggregates_download_redirects_to_presigned_url_for_json(): void
    {
        Storage::fake('s3ds');
        Storage::disk('s3ds')->put('aggregates-2026-06-01.json', '{"aggregates":[]}');

        $response = $this->get(route('aggregates.download', [
            'date' => '2026-06-01',
            'ext' => 'json',
        ]));

        $response->assertRedirect();
    }

    public function test_aggregates_download_returns_404_when_file_is_missing(): void
    {
        Storage::fake('s3ds');

        $response = $this->get(route('aggregates.download', [
            'date' => '2026-06-01',
            'ext' => 'csv',
        ]));

        $response->assertNotFound();
        $this->assertDatabaseCount('download_events', 0);
    }

    public function test_aggregates_download_returns_404_for_invalid_extension(): void
    {
        Storage::fake('s3ds');
        Storage::disk('s3ds')->put('aggregates-2026-06-01.txt', 'unsupported');

        $response = $this->get(route('aggregates.download', [
            'date' => '2026-06-01',
            'ext' => 'txt',
        ]));

        $response->assertNotFound();
    }

    public function test_aggregates_download_returns_404_for_invalid_date_format(): void
    {
        Storage::fake('s3ds');
        Storage::disk('s3ds')->put('aggregates-2026-06-1.csv', 'platform_id,count');

        $response = $this->get(route('aggregates.download', [
            'date' => '2026-06-1',
            'ext' => 'csv',
        ]));

        $response->assertNotFound();
    }
}
