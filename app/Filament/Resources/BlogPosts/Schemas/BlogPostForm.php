<?php

namespace App\Filament\Resources\BlogPosts\Schemas;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/**
 * Written for staff with no technical background: step-numbered sections, a
 * Word-like editor with a picture button, and everything optional filled in
 * for them (web address, summary, read time).
 */
class BlogPostForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Step 1 · Title & cover photo')
                    ->description('The headline readers see first, and the big photo at the top of the post.')
                    ->icon('heroicon-o-photo')
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('title')
                            ->label('Blog title')
                            ->placeholder('e.g. Koh Kood, Thailand – The Hidden Island Paradise')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            // Only on create: changing a live post's slug breaks its old links.
                            ->afterStateUpdated(function ($state, $set, string $operation) {
                                if ($operation === 'create') {
                                    $set('slug', Str::slug($state));
                                }
                            }),

                        FileUpload::make('cover_image_path')
                            ->label('Cover photo')
                            ->disk('public')
                            ->image()
                            ->imageEditor()
                            ->imagePreviewHeight('200')
                            ->maxSize(8192)
                            ->saveUploadedFileUsing(fn ($file) => app(\App\Services\ImageOptimizer::class)->optimizeAndSave($file, 'hero', 'blog-covers'))
                            ->helperText('Drag a photo here or click to choose one (JPG or PNG, up to 8 MB). A wide landscape photo looks best.'),
                    ]),

                Section::make('Step 2 · Write the article')
                    ->description('Type or paste your article. Use the toolbar like in Word: headings, bold, bullet lists, links, and the picture button to add photos anywhere in the text.')
                    ->icon('heroicon-o-pencil-square')
                    ->columnSpanFull()
                    ->schema([
                        RichEditor::make('body')
                            ->label('Article')
                            ->required()
                            ->toolbarButtons([
                                ['h2', 'h3'],
                                ['bold', 'italic', 'underline', 'link'],
                                ['bulletList', 'orderedList', 'blockquote'],
                                ['attachFiles'],
                                ['undo', 'redo'],
                            ])
                            ->fileAttachmentsDisk('public')
                            ->fileAttachmentsDirectory('blog')
                            ->fileAttachmentsVisibility('public')
                            ->fileAttachmentsAcceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->fileAttachmentsMaxSize(8192)
                            // Older posts were saved as plain text: turn blank-line breaks into paragraphs.
                            ->formatStateUsing(fn (?string $state) => BlogPost::plainTextToHtml($state))
                            ->helperText('Tip: use "H2" for each main section heading and "H3" for smaller sub-headings. Pasting from Word or Google Docs keeps the formatting.')
                            ->extraInputAttributes(['style' => 'min-height: 28rem']),

                        Textarea::make('excerpt')
                            ->label('Short summary (optional)')
                            ->placeholder('Leave empty and we will use the first lines of the article.')
                            ->helperText('Two or three lines shown on the blog card and in Google results.')
                            ->rows(3)
                            ->maxLength(500),
                    ]),

                Section::make('Step 3 · Category & publishing')
                    ->icon('heroicon-o-rocket-launch')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('blog_category_id')
                            ->label('Category')
                            ->relationship('category', 'name')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->helperText('Pick one, or press + to add a new category.')
                            ->createOptionForm([
                                TextInput::make('name')->label('Category name')->required()->maxLength(100),
                            ])
                            ->createOptionUsing(function (array $data): int {
                                $slug = Str::slug($data['name']);
                                $base = $slug;
                                for ($n = 2; BlogCategory::where('slug', $slug)->exists(); $n++) {
                                    $slug = $base.'-'.$n;
                                }

                                return BlogCategory::create(['name' => $data['name'], 'slug' => $slug, 'is_active' => true])->getKey();
                            }),

                        DateTimePicker::make('published_at')
                            ->label('Publish date')
                            ->default(now())
                            ->native(false)
                            ->helperText('Leave as now, or pick a later date to schedule the post.')
                            ->nullable(),

                        Toggle::make('is_active')
                            ->label('Show on website')
                            ->helperText('Keep this OFF while writing (saved as a draft). Turning it ON publishes the post AND emails it to all newsletter subscribers, so switch it on only when the post is final.')
                            ->default(false),

                        Toggle::make('is_trending')
                            ->label('Feature on the home page slider')
                            ->default(false),
                    ]),

                Section::make('Advanced (optional)')
                    ->description('Filled in automatically. Change only if you know you need to.')
                    ->icon('heroicon-o-cog-6-tooth')
                    ->collapsed()
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('slug')
                            ->label('Web address')
                            ->prefix('tytluxe.in/blog/')
                            ->helperText('Made from the title. Avoid changing it after publishing: old links would stop working.')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->columnSpanFull(),

                        TextInput::make('read_time_minutes')
                            ->label('Read time (minutes)')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(120)
                            ->placeholder('Auto')
                            ->helperText('Leave empty to work it out from the article length.'),

                        TextInput::make('sort_order')
                            ->label('Position in the list')
                            ->numeric()
                            ->default(0)
                            ->helperText('0 = newest first. Use -1 to pin a post above the rest.'),

                        TextInput::make('cover_image_url')
                            ->label('Cover photo from a link instead of an upload')
                            ->url()
                            ->maxLength(1000)
                            ->helperText('Used only when no cover photo is uploaded above.')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
