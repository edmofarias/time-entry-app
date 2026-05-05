<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TimeEntry extends Model
{
    use HasFactory;

    protected $fillable = ['company_id', 'employee_id', 'project_id', 'task_id', 'entry_date', 'minutes'];

    protected $appends = ['formatted_hours'];

    protected function formattedHours(): Attribute
    {
        return Attribute::make(
            get: fn () => sprintf('%02d:%02d', intdiv($this->minutes, 60), $this->minutes % 60),
        );
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
