<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\App\Journals;

use App\Models\Journal;
use App\Models\JournalAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class JournalAttachmentControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function owner_can_upload_view_and_delete_private_attachment_while_other_users_are_blocked(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $other = User::factory()->create();

        $journal = Journal::factory()->create([
            'user_id' => $owner->id,
        ]);

        $file = UploadedFile::fake()->createWithContent('dinner.txt', 'Dinner photo placeholder');

        $this->actingAs($owner)
            ->post(route('journal.attachments.store', ['slug' => $journal->slug]), [
                'file' => $file,
                'caption' => 'Dinner in Milan',
                'source_reference' => 'camera-roll:123',
            ])
            ->assertRedirect();

        $attachment = JournalAttachment::query()->where('journal_id', $journal->id)->firstOrFail();
        $this->assertSame('local', $attachment->disk);
        $this->assertSame('Dinner in Milan', $attachment->caption);
        Storage::disk('local')->assertExists($attachment->storage_path);

        $this->actingAs($owner)
            ->get(route('journal.attachments.show', [
                'slug' => $journal->slug,
                'attachment' => $attachment->id,
            ]))
            ->assertOk();

        $this->actingAs($other)
            ->get(route('journal.attachments.show', [
                'slug' => $journal->slug,
                'attachment' => $attachment->id,
            ]))
            ->assertNotFound();

        $this->actingAs($other)
            ->delete(route('journal.attachments.destroy', [
                'slug' => $journal->slug,
                'attachment' => $attachment->id,
            ]))
            ->assertNotFound();

        $this->actingAs($owner)
            ->delete(route('journal.attachments.destroy', [
                'slug' => $journal->slug,
                'attachment' => $attachment->id,
            ]))
            ->assertRedirect();

        $this->assertDatabaseMissing('journal_attachments', ['id' => $attachment->id]);
        Storage::disk('local')->assertMissing($attachment->storage_path);
    }
}
