<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use App\Mail\BlogNewsletterMail;
use App\Models\NewsletterSubscriber;

class BlogPost extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    protected static function booted()
    {
        // Fill what staff may leave empty: the card summary and the read time.
        static::saving(function (BlogPost $post) {
            $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string) $post->body)))));

            if (blank($post->excerpt) && $text !== '') {
                $post->excerpt = \Illuminate\Support\Str::limit($text, 200);
            }
            if (blank($post->read_time_minutes)) {
                $post->read_time_minutes = max(1, (int) ceil(str_word_count($text) / 200));
            }
        });

        static::created(function ($blogPost) {
            if ($blogPost->is_active) {
                static::sendNewsletter($blogPost);
            }
        });

        static::updated(function ($blogPost) {
            // Check if is_active was just changed to true
            if ($blogPost->isDirty('is_active') && $blogPost->is_active) {
                static::sendNewsletter($blogPost);
            }
        });
    }

    /** Old posts were typed as plain text; give the editor real paragraphs. */
    public static function plainTextToHtml(?string $body): ?string
    {
        if (blank($body) || $body !== strip_tags($body)) {
            return $body;
        }

        return collect(preg_split('/\R{2,}/', trim($body)))
            ->map(fn ($para) => '<p>'.nl2br(e(trim($para))).'</p>')
            ->implode('');
    }

    protected static function sendNewsletter($blogPost)
    {
        $subscribers = NewsletterSubscriber::whereNull('unsubscribed_at')->get();
        foreach ($subscribers as $subscriber) {
            Mail::to($subscriber->email)->send(new BlogNewsletterMail($blogPost));
        }
    }

    protected $casts = [
        'published_at'  => 'datetime',
        'is_trending'   => 'boolean',
        'is_active'     => 'boolean',
    ];

    public function category()
    {
        return $this->belongsTo(BlogCategory::class, 'blog_category_id');
    }

    /**
     * Resolved public cover image URL: an uploaded file takes priority over the external URL.
     */
    public function getResolvedCoverImageAttribute(): ?string
    {
        if ($this->cover_image_path && Storage::disk('public')->exists($this->cover_image_path)) {
            return Storage::disk('public')->url($this->cover_image_path);
        }

        return $this->cover_image_url ?: null;
    }

    public function scopeTrending($query)
    {
        return $query->where('is_trending', true)->where('is_active', true)->orderBy('sort_order');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }

    /**
     * What visitors see: switched on and past its Publish Date (no date =
     * straight away), so a future date schedules the post.
     */
    public function scopeLive($query)
    {
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    /** "Position in the list" first; among equal positions, newest first. */
    public function scopeInListOrder($query)
    {
        return $query->orderBy('sort_order')->orderByRaw('COALESCE(published_at, created_at) DESC')->orderByDesc('id');
    }
}
