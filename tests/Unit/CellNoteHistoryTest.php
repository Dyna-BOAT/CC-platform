<?php

namespace Tests\Unit;

use App\Support\CellNoteHistory;
use PHPUnit\Framework\TestCase;

class CellNoteHistoryTest extends TestCase
{
    public function test_first_save_is_the_only_row(): void
    {
        $note = CellNoteHistory::apply(null, '120+30=150', 4, 'Ana', '13.10.2026 14:00');

        $this->assertSame('120+30=150', $note['text']);
        $entries = CellNoteHistory::entries($note);
        $this->assertCount(1, $entries);
        $this->assertSame('Ana', $entries[0]['name']);
        $this->assertSame('120+30=150', $entries[0]['text']);
        $this->assertFalse($entries[0]['cleared']);
    }

    public function test_next_save_keeps_the_previous_text(): void
    {
        $first = [
            'user_id' => 4,
            'name' => 'Ana',
            'text' => '100',
            'at' => '13.10.2026 14:00',
        ];
        $note = CellNoteHistory::apply($first, '120+30=150', 8, 'Marko', '13.10.2026 15:00');
        $entries = CellNoteHistory::entries($note);

        $this->assertSame('120+30=150', $entries[0]['text']);
        $this->assertSame('Marko', $entries[0]['name']);
        $this->assertSame('100', $entries[1]['text']);
        $this->assertSame('Ana', $entries[1]['name']);
    }

    public function test_same_text_does_not_add_another_row(): void
    {
        $first = CellNoteHistory::apply(null, '150', 4, 'Ana', '13.10.2026 14:00');
        $again = CellNoteHistory::apply($first, '150', 8, 'Marko', '13.10.2026 15:00');

        $this->assertCount(1, CellNoteHistory::entries($again));
        $this->assertSame('Ana', $again['name']);
    }

    public function test_clear_keeps_older_text_and_marks_the_latest_as_cleared(): void
    {
        $first = CellNoteHistory::apply(null, '150', 4, 'Ana', '13.10.2026 14:00');
        $cleared = CellNoteHistory::apply($first, '', 8, 'Marko', '13.10.2026 16:00');
        $entries = CellNoteHistory::entries($cleared);

        $this->assertSame('', $cleared['text']);
        $this->assertTrue($entries[0]['cleared']);
        $this->assertSame('150', $entries[1]['text']);
    }

    public function test_empty_save_on_an_empty_cell_drops_the_note(): void
    {
        $this->assertNull(CellNoteHistory::apply(null, '   ', 4, 'Ana', '13.10.2026 14:00'));
    }

    public function test_current_note_without_history_still_shows_one_row(): void
    {
        $entries = CellNoteHistory::entries([
            'name' => 'Ana',
            'text' => '80',
            'at' => '01.10.2026 09:00',
        ]);

        $this->assertCount(1, $entries);
        $this->assertSame('80', $entries[0]['text']);
    }
}
