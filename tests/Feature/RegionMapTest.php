<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\Source;
use App\Models\User;
use App\Services\RegionMapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegionMapTest extends TestCase
{
    use RefreshDatabase;

    private function makePost(string $region, string $sentiment, int $severity, ?Category $cat = null, string $when = 'now'): Post
    {
        $source = Source::firstOrCreate(['name' => 'Тест'], ['type' => 'news']);
        $p = Post::create([
            'source_id' => $source->id, 'title' => 't', 'body' => 'b', 'region' => $region,
            'published_at' => now()->modify($when), 'sentiment' => $sentiment,
            'severity_score' => $severity, 'severity' => $severity >= 60 ? 'high' : 'low',
        ]);
        if ($cat) {
            $p->categories()->attach($cat->id, ['score' => 3, 'is_primary' => true]);
        }

        return $p;
    }

    public function test_guest_is_redirected(): void
    {
        $this->get('/map')->assertRedirect('/login');
    }

    public function test_operator_sees_map_with_regions(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $this->makePost('Алматы', 'negative', 80);

        $this->actingAs($user)->get('/map')
            ->assertOk()
            ->assertSee('Өңірлер картасы')
            ->assertSee('Алматы');
    }

    public function test_risk_index_and_ordering(): void
    {
        $housing = Category::create(['name' => 'ЖКХ', 'color' => '#f00']);
        // Алматы: 2 теріс / 2, орташа ауырлық 80 -> 100*0.5 + 80*0.5 = 90
        $this->makePost('Алматы', 'negative', 80, $housing);
        $this->makePost('Алматы', 'negative', 80, $housing);
        // Астана: 0 теріс / 2, ауырлық 10 -> 5
        $this->makePost('Астана', 'positive', 10);
        $this->makePost('Астана', 'neutral', 10);
        // кезеңнен тыс — есептелмейді
        $this->makePost('Шымкент', 'negative', 90, null, '-60 days');

        $rows = app(RegionMapService::class)->build(now()->subDays(29), now()->addMinute());

        $this->assertCount(2, $rows);
        $this->assertSame('Алматы', $rows[0]['region']);
        $this->assertSame(90, $rows[0]['risk']);
        $this->assertSame('high', $rows[0]['level']);
        $this->assertSame('ЖКХ', $rows[0]['top_category']);
        $this->assertSame(5, $rows[1]['risk']);
        $this->assertSame('low', $rows[1]['level']);
        $this->assertNotNull($rows[0]['lat']);
    }

    public function test_category_filter(): void
    {
        $housing = Category::create(['name' => 'ЖКХ', 'color' => '#f00']);
        $this->makePost('Алматы', 'negative', 80, $housing);
        $this->makePost('Астана', 'negative', 80);

        $rows = app(RegionMapService::class)->build(now()->subDay(), now()->addMinute(), $housing->id);

        $this->assertSame(['Алматы'], array_column($rows, 'region'));
    }
}
