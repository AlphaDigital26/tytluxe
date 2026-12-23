<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A place guests asked for from the hotel search ("Let us know"). */
class DestinationRequest extends Model
{
    protected $guarded = [];

    protected $casts = [
        'last_requested_at' => 'datetime',
        'handled_at' => 'datetime',
    ];

    /** Saves a request, or counts it again if someone already asked for the same place. */
    public static function record(string $query, ?int $userId = null): self
    {
        $query = trim(preg_replace('/\s+/', ' ', $query));
        $key = mb_strtolower($query);

        $request = self::firstOrNew(['query_key' => $key]);
        $request->query = $request->exists ? $request->query : $query;
        $request->times_requested = $request->exists ? $request->times_requested + 1 : 1;
        $request->last_user_id = $userId ?? $request->last_user_id;
        $request->last_requested_at = now();
        $request->handled_at = null; // asked again: back on the team's list
        $request->save();

        return $request;
    }

    public function lastUser() { return $this->belongsTo(User::class, 'last_user_id'); }
}
