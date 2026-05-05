<?php

namespace App\Services;

use App\Models\TimeEntry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TimeEntryService
{
    public function __construct(private readonly HoursParser $hoursParser) {}

    public function listPaginated(array $filters): LengthAwarePaginator
    {
        $sortMap = [
            'company'  => 'companies.name',
            'date'     => 'time_entries.entry_date',
            'employee' => 'employees.name',
            'project'  => 'projects.name',
            'task'     => 'tasks.name',
            'hours'    => 'time_entries.minutes',
        ];

        $sort      = $filters['sort'] ?? 'date';
        $direction = $filters['direction'] ?? 'desc';
        $perPage   = (int) ($filters['per_page'] ?? 15);

        $query = TimeEntry::query()
            ->with(['company', 'employee', 'project', 'task'])
            ->join('companies', 'companies.id', '=', 'time_entries.company_id')
            ->join('employees', 'employees.id', '=', 'time_entries.employee_id')
            ->join('projects', 'projects.id', '=', 'time_entries.project_id')
            ->join('tasks', 'tasks.id', '=', 'time_entries.task_id')
            ->select('time_entries.*');

        if (! empty($filters['company_id'])) {
            $query->where('time_entries.company_id', $filters['company_id']);
        }

        if (! empty($filters['project_id'])) {
            $query->where('time_entries.project_id', $filters['project_id']);
        }

        if (! empty($filters['employee_id'])) {
            $query->where('time_entries.employee_id', $filters['employee_id']);
        }

        if (! empty($filters['date_from'])) {
            $query->where('time_entries.entry_date', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->where('time_entries.entry_date', '<=', $filters['date_to']);
        }

        if (! empty($filters['q'])) {
            $term = '%' . $filters['q'] . '%';
            $query->where(function ($sub) use ($term) {
                $sub->where('companies.name', 'like', $term)
                    ->orWhere('employees.name', 'like', $term)
                    ->orWhere('projects.name', 'like', $term)
                    ->orWhere('tasks.name', 'like', $term);
            });
        }

        $query->orderBy($sortMap[$sort] ?? 'time_entries.entry_date', $direction);

        if ($sort !== 'date') {
            $query->orderBy('time_entries.entry_date', 'desc');
        }

        $query->orderBy('time_entries.id', 'desc');

        return $query->paginate($perPage);
    }

    public function updateEntry(TimeEntry $entry, array $data): TimeEntry
    {
        $minutes = $this->hoursParser->parse($data['hours']);

        DB::transaction(function () use ($entry, $data, $minutes) {
            $conflicting = DB::table('time_entries')
                ->where('employee_id', $data['employee_id'])
                ->where('entry_date', $data['entry_date'])
                ->where('id', '!=', $entry->id)
                ->lockForUpdate()
                ->whereColumn('project_id', '!=', DB::raw((int) $data['project_id']))
                ->exists();

            if ($conflicting) {
                throw ValidationException::withMessages([
                    'project_id' => ['This employee already has entries for a different project on this date.'],
                ]);
            }

            $entry->update([
                'company_id'  => $data['company_id'],
                'employee_id' => $data['employee_id'],
                'project_id'  => $data['project_id'],
                'task_id'     => $data['task_id'],
                'entry_date'  => $data['entry_date'],
                'minutes'     => $minutes,
            ]);
        });

        return $entry->fresh(['company', 'employee', 'project', 'task']);
    }

    public function storeBatch(array $rows): Collection
    {
        $parsedRows = [];
        $parseErrors = [];

        foreach ($rows as $i => $row) {
            try {
                $minutes = $this->hoursParser->parse($row['hours']);
                $parsedRows[$i] = array_merge($row, ['minutes' => $minutes]);
            } catch (\InvalidArgumentException $e) {
                $parseErrors["entries.{$i}.hours"] = [$e->getMessage()];
            }
        }

        if (! empty($parseErrors)) {
            throw ValidationException::withMessages($parseErrors);
        }

        // BR2: check for conflicting projects within the batch itself
        $groupProjects = [];
        $conflictErrors = [];

        foreach ($parsedRows as $i => $row) {
            $key = "{$row['employee_id']}|{$row['entry_date']}";
            if (! isset($groupProjects[$key])) {
                $groupProjects[$key] = ['project_id' => $row['project_id'], 'index' => $i];
            } elseif ($groupProjects[$key]['project_id'] !== (int) $row['project_id']) {
                $conflictErrors["entries.{$i}.project_id"] = [
                    'This employee already has a different project assigned on this date.',
                ];
                $conflictErrors["entries.{$groupProjects[$key]['index']}.project_id"] = [
                    'This employee already has a different project assigned on this date.',
                ];
            }
        }

        if (! empty($conflictErrors)) {
            throw ValidationException::withMessages($conflictErrors);
        }

        // Pre-build lookup tables once, outside the transaction.
        // $batchProjectMap : 'empId|date' => expected project_id (int)
        // $slotRowMap      : 'empId|date' => [batch indices] for error attribution
        $batchProjectMap = [];
        $slotRowMap = [];

        foreach ($parsedRows as $i => $row) {
            $key = "{$row['employee_id']}|{$row['entry_date']}";
            $batchProjectMap[$key] = (int) $row['project_id'];
            $slotRowMap[$key][] = $i;
        }

        $insertedIds = DB::transaction(function () use ($parsedRows, $batchProjectMap, $slotRowMap) {
            // BR2 — single SELECT FOR UPDATE covering all (employee_id, entry_date) slots.
            $existing = DB::table('time_entries')
                ->where(function ($q) use ($slotRowMap) {
                    foreach (array_keys($slotRowMap) as $key) {
                        [$empId, $date] = explode('|', $key);
                        $q->orWhere(fn ($sub) => $sub
                            ->where('employee_id', $empId)
                            ->where('entry_date', $date));
                    }
                })
                ->lockForUpdate()
                ->get(['employee_id', 'entry_date', 'project_id']);

            // O(existing_rows) conflict check — no inner re-scan of parsedRows.
            $conflictErrors = [];

            foreach ($existing as $record) {
                $key = "{$record->employee_id}|{$record->entry_date}";

                if ((int) $record->project_id !== $batchProjectMap[$key]) {
                    foreach ($slotRowMap[$key] as $i) {
                        $conflictErrors["entries.{$i}.project_id"] = [
                            'This employee already has entries for a different project on this date.',
                        ];
                    }
                }
            }

            if (! empty($conflictErrors)) {
                throw ValidationException::withMessages($conflictErrors);
            }

            // Insert each row and collect the auto-generated IDs.
            $now = now();
            $insertedIds = [];

            foreach ($parsedRows as $row) {
                $insertedIds[] = DB::table('time_entries')->insertGetId([
                    'company_id'  => $row['company_id'],
                    'employee_id' => $row['employee_id'],
                    'project_id'  => $row['project_id'],
                    'task_id'     => $row['task_id'],
                    'entry_date'  => $row['entry_date'],
                    'minutes'     => $row['minutes'],
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }

            return $insertedIds;
        });

        return TimeEntry::whereIn('id', $insertedIds)
            ->with(['company', 'employee', 'project', 'task'])
            ->get();
    }
}
