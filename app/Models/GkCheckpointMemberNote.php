<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GkCheckpointMemberNote extends Model
{
    use \App\Models\Concerns\UsesWibDates;

    protected $table = 'gk_checkpoint_member_notes';

    protected $fillable = ['id_booking', 'id_pendaki', 'id_post', 'phase', 'note', 'version', 'id_client_event', 'updated_by'];

    protected $casts = [
        'version' => 'integer',
    ];

    public function post()
    {
        return $this->belongsTo(GkPost::class, 'id_post');
    }

    public function pendaki()
    {
        return $this->belongsTo(gk_pendaki::class, 'id_pendaki');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
