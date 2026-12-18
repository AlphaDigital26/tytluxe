<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Enquiry extends Model
{
    /** @use HasFactory<\Database\Factories\EnquiryFactory> */
    use HasFactory, \App\Traits\ResolvesVerticalReference;

    protected $guarded = [];

    public function user() { return $this->belongsTo(User::class); }
    public function agent() { return $this->belongsTo(User::class, 'agent_id'); }
    public function assignedAgent() { return $this->belongsTo(Admin::class, 'assigned_agent_id'); }
    public function offers() { return $this->hasMany(Offer::class); }

    /** The package asked about (only meaningful when vertical is 'package'). */
    public function package() { return $this->belongsTo(Package::class, 'reference_id'); }

    /** The package, only for package enquiries (reference_id points elsewhere for hotels etc.). */
    public function packageOrNull(): ?Package
    {
        return $this->vertical === 'package' ? $this->package : null;
    }

    public function hotel() { return $this->belongsTo(Hotel::class, 'reference_id'); }

    /** The hotel, only for hotel enquiries. */
    public function hotelOrNull(): ?Hotel
    {
        return $this->vertical === 'hotel' ? $this->hotel : null;
    }
}
