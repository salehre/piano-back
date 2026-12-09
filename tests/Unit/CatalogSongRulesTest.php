<?php

namespace Tests\Unit;

use App\Support\CatalogSongRules;
use PHPUnit\Framework\TestCase;

class CatalogSongRulesTest extends TestCase
{
    /** @return array<string, mixed> */
    private function input(array $over = []): array
    {
        return $over + [
            'titles' => ['fa' => 'ای ستاره', 'en' => ''],
            'composer' => 'Traditional', 'level' => 1, 'category' => 'kids',
            'bpm' => 100, 'beatsPerBar' => 4, 'pickup' => 0,
            'right' => 'C4:1 C4:1 G4:1 G4:1 | A4+C5:2 r:1', 'left' => '', 'isPublished' => true,
        ];
    }

    public function test_valid_input_is_normalized(): void
    {
        [$data, $error] = CatalogSongRules::validate($this->input());
        $this->assertNull($error);
        $this->assertSame(['fa' => 'ای ستاره'], $data['titles']);
        $this->assertNull($data['left_track']);
        $this->assertSame(6, CatalogSongRules::countNotes($data['right_track']));
    }

    public function test_rest_tokens_are_not_notes(): void
    {
        $this->assertSame(1, CatalogSongRules::countNotes('r:2 C4:1'));
    }

    public function test_bad_tracks_are_rejected(): void
    {
        foreach (['H4:1', 'C4', 'C4:0', 'C4:abc', 'C4:99', 'C4+X4:1', 'C4:1:2'] as $bad) {
            $this->assertNull(CatalogSongRules::countNotes($bad), $bad);
            [, $error] = CatalogSongRules::validate($this->input(['right' => $bad]));
            $this->assertSame('admin.errors.songs.track', $error['key'], $bad);
        }
    }

    public function test_needs_title_and_notes(): void
    {
        [, $e1] = CatalogSongRules::validate($this->input(['titles' => ['fa' => ' ']]));
        $this->assertSame('admin.errors.songs.noTitle', $e1['key']);
        [, $e2] = CatalogSongRules::validate($this->input(['right' => 'r:4']));
        $this->assertSame('admin.errors.songs.noNotes', $e2['key']);
    }

    public function test_numeric_ranges(): void
    {
        $this->assertSame('admin.errors.songs.bpm', CatalogSongRules::validate($this->input(['bpm' => 10]))[1]['key']);
        $this->assertSame('admin.errors.songs.bpm', CatalogSongRules::validate($this->input(['bpm' => '100']))[1]['key']);
        $this->assertSame('admin.errors.songs.level', CatalogSongRules::validate($this->input(['level' => 4]))[1]['key']);
        $this->assertSame('admin.errors.songs.category', CatalogSongRules::validate($this->input(['category' => 'custom']))[1]['key']);
        $this->assertSame('admin.errors.songs.beatsPerBar', CatalogSongRules::validate($this->input(['beatsPerBar' => 0]))[1]['key']);
        $this->assertSame('admin.errors.songs.pickup', CatalogSongRules::validate($this->input(['pickup' => -1]))[1]['key']);
        $this->assertNull(CatalogSongRules::validate($this->input(['pickup' => 1.5]))[1]);
    }
}
