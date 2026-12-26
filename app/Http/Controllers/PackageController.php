<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PackageController extends Controller
{
    public function packages()
    {
        $packages = \App\Models\Package::with(['destination', 'images', 'inclusions'])
            ->where('is_active', true)
            ->get();
        
        return view('pages.packages', compact('packages'));
    }

    public function packageDetails($slug)
    {
        $package = \App\Models\Package::with([
            'destination',
            'images',
            'inclusions',
            'exclusions',
            'itineraryDays',
            'highlights',
            'departures',
            'flights',
            'stays.hotel.destination',
            'stays.hotel.images' => \App\Models\Hotel::visibleImagesConstraint(),
            'reviews' => fn ($q) => $q->where('is_published', true),
        ])->where('slug', $slug)
            // Switched-off packages are hidden from guests; admins can still preview them.
            ->when(! auth('admin')->check(), fn ($q) => $q->where('is_active', true))
            ->firstOrFail();

        return view('pages.package-details', compact('package'));
    }

    public function downloadItinerary($slug)
    {
        $package = \App\Models\Package::with([
            'destination', 'images', 'inclusions', 'exclusions', 'itineraryDays', 'departures', 'highlights'
        ])->where('slug', $slug)
            // Switched-off packages stay private; admins can still preview them.
            ->when(! auth('admin')->check(), fn ($q) => $q->where('is_active', true))
            ->firstOrFail();

        try {
            $filename = ($package->slug ?? 'package') . '-itinerary.pdf';

            $pdfPath = $this->ensurePdfPathForPackage($package);

            return response()->download($pdfPath, $filename, [
                'Content-Type' => 'application/pdf',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]);
        } catch (\Throwable $e) {
            \Log::error('Itinerary PDF generation failed: ' . $e->getMessage());
            return back()->with('error', 'Sorry, the itinerary PDF could not be generated right now. Please try again shortly.');
        }
    }

    /**
     * Render the itinerary PDF using headless Chrome (Browsershot/Puppeteer),
     * as a single continuous page with the footer flush at the bottom.
     *
     * Two-pass: first render off-screen to measure the real laid-out content
     * height (Chrome does real layout, so this is exact — no DomPDF-style
     * approximation needed), then render again at that exact page height.
     */
    private function renderItineraryPdf(string $view, array $data): string
    {
        $html = view($view, $data)->render();

        // Body is authored at a fixed 794px width (A4 width @ 96dpi).
        $widthPx = 794;
        $pxPerMm = 96 / 25.4;
        $widthMm = round($widthPx / $pxPerMm, 2);

        // Per-render profile dir: a shared one gets locked by concurrent renders and
        // becomes unwritable for www-data once a root-run artisan command creates it.
        $userDataDir = rtrim(config('browsershot.user_data_dir', '/tmp/chrome-userdata'), '/')
            . '-' . \Illuminate\Support\Str::random(12);

        $newBrowsershot = function () use ($html, $userDataDir) {
            $b = \Spatie\Browsershot\Browsershot::html($html);

            // Use config() — NOT env() — so values work even when config is cached
            // (php artisan optimize caches config; direct env() calls return null in production)
            if ($nodeBinary = config('browsershot.node_binary')) {
                $b->setNodeBinary($nodeBinary);
            }
            if ($chromePath = config('browsershot.chrome_path')) {
                $b->setChromePath($chromePath);
            }

            return $b
                ->timeout(120)
                ->setOption('protocolTimeout', 90000)
                ->noSandbox()
                ->showBackground()
                ->newHeadless()
                ->addChromiumArguments([
                    'headless'              => 'new',  // --headless=new
                    'disable-gpu',                      // --disable-gpu
                    'disable-extensions',               // --disable-extensions
                    'disable-dev-shm-usage',            // prevents /dev/shm crashes on VPS
                    'disable-crash-reporter',           // stops crashpad trying to write files
                    'no-first-run',                     // skips first-run setup dialogs
                    'no-zygote',                        // needed in some containerised envs
                    'user-data-dir' => $userDataDir,
                ]);
        };

        try {
            // ── Pass 1: measure the exact bottom of the .footer element ──────────
            // Using getBoundingClientRect().bottom instead of scrollHeight ensures
            // the PDF is trimmed precisely at the footer's last pixel — no trailing
            // whitespace, no matter how long or short the content is.
            $heightPx = (int) $newBrowsershot()
                ->windowSize($widthPx, 200)
                ->evaluate('Math.ceil(document.querySelector(".footer").getBoundingClientRect().bottom)');

            $heightMm = round(max($heightPx, 200) / $pxPerMm, 2);

            // ── Pass 2: render the final PDF at the exact height ─────────────────
            return $newBrowsershot()
                ->windowSize($widthPx, $heightPx)
                ->paperSize($widthMm, $heightMm, 'mm')
                ->margins(0, 0, 0, 0)
                ->pdf();
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($userDataDir);
        }
    }

    public function guestDownloadItinerary(Request $request, $slug)
    {
        $request->validate([
            'name'  => 'required|string|max:255',
            'phone' => ['required', 'max:20', 'regex:/^\+?[\d\s-]{7,20}$/'],
            'email' => ['required', 'max:255', new \App\Rules\BookableEmail],
        ], ['phone.regex' => 'Please enter a valid phone number.']);

        $package = \App\Models\Package::with([
            'destination', 'images', 'inclusions', 'exclusions', 'itineraryDays', 'departures', 'highlights'
        ])->where('slug', $slug)
            // Switched-off packages stay private; admins can still preview them.
            ->when(! auth('admin')->check(), fn ($q) => $q->where('is_active', true))
            ->firstOrFail();

        \App\Models\ItineraryDownload::create([
            'package_id' => $package->id,
            'name'       => $request->name,
            'phone'      => $request->phone,
            'email'      => $request->email,
        ]);

        try {
            $filename = ($package->slug ?? 'package') . '-itinerary.pdf';

            $pdfPath = $this->ensurePdfPathForPackage($package);

            return response()->download($pdfPath, $filename, [
                'Content-Type' => 'application/pdf',
            ]);
        } catch (\Throwable $e) {
            \Log::error('Itinerary PDF generation failed: ' . $e->getMessage());

            // AJAX request (fetch from the modal) — return HTTP 500 so JS catch() handles it
            if ($request->expectsJson() || $request->ajax()) {
                return response('PDF generation failed. Please try again shortly.', 500);
            }

            return back()->with('error', 'Sorry, the itinerary PDF could not be generated right now. Please try again shortly.');
        }
    }

    /**
     * Ensure the package PDF exists on disk and return its full absolute path.
     * Caching makes downloads instantaneous (<50ms) directly from disk.
     */
    public function ensurePdfPathForPackage(\App\Models\Package $package, bool $forceRegenerate = false): string
    {
        $cacheDir = storage_path('app/itineraries');
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0775, true);
        }

        $cacheFile = $cacheDir . '/' . $package->id . '.pdf';
        $packageTime = $package->updated_at ? $package->updated_at->timestamp : 0;
        // A change to the itinerary design also makes every saved PDF stale.
        $packageTime = max($packageTime, (int) @filemtime(resource_path('views/pdf/sample-itinerary.blade.php')));

        // If file exists, is not empty, and was generated after the package's last update
        if (!$forceRegenerate && file_exists($cacheFile) && filesize($cacheFile) > 0 && filemtime($cacheFile) >= $packageTime) {
            return $cacheFile;
        }

        $pdf = $this->renderItineraryPdf('pdf.sample-itinerary', compact('package'));
        file_put_contents($cacheFile, $pdf);

        return $cacheFile;
    }

    /**
     * Retrieve the cached itinerary PDF binary data.
     */
    public function getPdfForPackage(\App\Models\Package $package, bool $forceRegenerate = false): string
    {
        $path = $this->ensurePdfPathForPackage($package, $forceRegenerate);
        return file_get_contents($path);
    }

    public function storeReview(Request $request, $slug)
    {
        $package = \App\Models\Package::where('slug', $slug)->firstOrFail();

        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'title' => 'nullable|string|max:255',
            'body'   => 'required|string|max:1000',
            'rating_guide' => 'nullable|integer|min:1|max:5',
            'rating_accommodation' => 'nullable|integer|min:1|max:5',
            'rating_value' => 'nullable|integer|min:1|max:5',
            'rating_itinerary' => 'nullable|integer|min:1|max:5',
            'images.*' => 'nullable|image|max:2048', // up to 2MB per image
        ]);

        if (! $package->canBeReviewedBy(auth()->id())) {
            return back()->with('error', 'You can review this package once you have completed the trip (one review per trip).');
        }

        $imagePaths = [];
        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $image) {
                $imagePaths[] = $image->store('reviews', 'public');
            }
        }

        \App\Models\Review::create([
            'user_id'      => auth()->id(),
            'vertical'     => 'package',
            'reference_id' => $package->id,
            'author_name'  => auth()->user()->name,
            'title'        => $request->title,
            'rating'       => $request->rating,
            'rating_guide' => $request->rating_guide,
            'rating_accommodation' => $request->rating_accommodation,
            'rating_value' => $request->rating_value,
            'rating_itinerary' => $request->rating_itinerary,
            'images'       => $imagePaths,
            'body'         => $request->body,
            'is_published' => true,
        ]);

        return back()->with('success', 'Your review has been submitted successfully.');
    }
}
