<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentStatusHistory extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'appointment_status_history';

    protected $fillable = ['appointment_id', 'previous_status', 'new_status', 'changed_by_user_id', 'notes'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'previous_status' => AppointmentStatus::class, 'new_status' => AppointmentStatus::class];
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}
