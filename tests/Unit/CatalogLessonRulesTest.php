<?php

namespace Tests\Unit;

use App\Support\CatalogLessonRules;
use PHPUnit\Framework\TestCase;

class CatalogLessonRulesTest extends TestCase
{
    /** @return array<string, mixed> */
    private function lesson(array $steps, array $over = []): array
    {
        return $over + ['isPublished' => true, 'titles' => ['fa' => 'درس'], 'descs' => [], 'steps' => $steps];
    }

    private function step(array $over = []): array
    {
        return $over + ['kind' => 'info', 'text' => ['en' => 'Hello'], 'notes' => [], 'staff' => null, 'quiz' => null];
    }

    private function key(array $steps): ?string
    {
        return CatalogLessonRules::validate($this->lesson($steps))[1]['key'] ?? null;
    }

    public function test_midi_numbers(): void
    {
        $this->assertSame(60, CatalogLessonRules::midi('C4'));
        $this->assertSame(61, CatalogLessonRules::midi('C#4'));
        $this->assertSame(48, CatalogLessonRules::midi('C3'));
        $this->assertNull(CatalogLessonRules::midi('H4'));
        $this->assertNull(CatalogLessonRules::midi('C'));
    }

    public function test_valid_lesson_is_normalized(): void
    {
        [$data, $e] = CatalogLessonRules::validate($this->lesson([
            $this->step(['text' => ['en' => ' Hi ', 'fa' => '']]),
            $this->step(['kind' => 'seq', 'notes' => ['C4', 'D4'], 'staff' => ['clef' => 'treble', 'beats' => [1, 2]]]),
            $this->step(['kind' => 'quiz', 'quiz' => ['options' => [['en' => 'A'], ['en' => 'B']]], 'notes' => ['C4']]),
        ]));
        $this->assertNull($e);
        $this->assertSame(['en' => 'Hi'], $data['steps'][0]['text']);
        $this->assertSame([], $data['steps'][2]['notes']); // نت آزمون نادیده گرفته می‌شه
    }

    public function test_step_rules(): void
    {
        $this->assertSame('admin.errors.lessons.kind', $this->key([$this->step(['kind' => 'video'])]));
        $this->assertSame('admin.errors.lessons.noText', $this->key([$this->step(['text' => ['en' => ' ']])]));
        $this->assertSame('admin.errors.lessons.noteCount', $this->key([$this->step(['kind' => 'seq', 'notes' => []])]));
        $this->assertSame('admin.errors.lessons.noteCount', $this->key([$this->step(['kind' => 'chord', 'notes' => ['C4']])]));
        $this->assertSame('admin.errors.lessons.note', $this->key([$this->step(['kind' => 'seq', 'notes' => ['X4']])]));
        $this->assertSame('admin.errors.lessons.noteRange', $this->key([$this->step(['kind' => 'seq', 'notes' => ['C6']])]));
        $this->assertSame('admin.errors.lessons.clef', $this->key([$this->step(['kind' => 'read', 'notes' => ['C4']])]));
        $this->assertNull($this->key([$this->step(['kind' => 'read', 'notes' => ['C4'], 'staff' => ['clef' => 'bass']])]));
    }

    public function test_display_only_staff_notes_may_exceed_play_range(): void
    {
        $this->assertNull($this->key([$this->step(['staff' => ['clef' => 'treble', 'notes' => ['E4', 'F5']]])]));
        $this->assertSame('admin.errors.lessons.beats', $this->key([$this->step(['staff' => ['clef' => 'treble', 'notes' => ['E4', 'F5'], 'beats' => [1]]])]));
    }

    public function test_quiz_rules(): void
    {
        $this->assertSame('admin.errors.lessons.optionCount', $this->key([$this->step(['kind' => 'quiz', 'quiz' => ['options' => [['en' => 'A']]]])]));
        $this->assertSame('admin.errors.lessons.optionCount', $this->key([$this->step(['kind' => 'quiz'])]));
        $this->assertSame('admin.errors.lessons.emptyOption', $this->key([$this->step(['kind' => 'quiz', 'quiz' => ['options' => [['en' => 'A'], ['en' => '']]]])]));
    }

    public function test_lesson_level_rules(): void
    {
        $this->assertSame('admin.errors.lessons.noSteps', $this->key([]));
        $this->assertSame('admin.errors.lessons.noTitle', CatalogLessonRules::validate($this->lesson([$this->step()], ['titles' => ['fa' => '']]))[1]['key']);
        $this->assertSame('admin.errors.lessons.tooManySteps', $this->key(array_fill(0, 41, $this->step())));
    }
}
