<?php

namespace Tests\Feature;

use App\Filament\Resources\BlogPosts\Pages\CreateBlogPost;
use App\Filament\Resources\BlogPosts\Pages\EditBlogPost;
use App\Models\Admin;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** Staff can write a post with only a title, an article and a category. */
class BlogAdminFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->actingAs(Admin::create(['name' => 'Super Admin', 'email' => 'boss@example.com', 'password' => 'secret-pass', 'role' => 'Super Admin', 'status' => 'Active']), 'admin');
    }

    public function test_a_post_saves_as_a_draft_with_summary_and_read_time_filled_in(): void
    {
        $cat = BlogCategory::create(['name' => 'Thailand', 'slug' => 'thailand', 'is_active' => true]);

        Livewire::test(CreateBlogPost::class)
            ->set('data.title', 'Koh Kood Guide')
            ->set('data.body', '<h2>Why visit</h2><p>'.str_repeat('Quiet beaches and clear water. ', 100).'</p>')
            ->set('data.blog_category_id', $cat->id)
            ->call('create')
            ->assertHasNoErrors();

        $post = BlogPost::firstOrFail();
        $this->assertSame('koh-kood-guide', $post->slug);
        $this->assertFalse($post->is_active, 'New posts start as drafts so no newsletter goes out by accident.');
        $this->assertStringStartsWith('Why visit Quiet beaches', $post->excerpt);
        $this->assertSame(3, $post->read_time_minutes);
        $this->assertStringContainsString('<h2>Why visit</h2>', $post->body);
    }

    public function test_an_old_plain_text_post_opens_in_the_editor_as_paragraphs(): void
    {
        $cat = BlogCategory::create(['name' => 'India', 'slug' => 'india', 'is_active' => true]);
        $post = BlogPost::create(['title' => 'Old', 'slug' => 'old', 'body' => "First para.\n\nSecond para.", 'blog_category_id' => $cat->id]);

        Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertStringContainsString('Second para.', $post->fresh()->body);
        $this->assertSame('<p>First para.</p><p>Second para.</p>', BlogPost::plainTextToHtml("First para.\n\nSecond para."));
    }
}
