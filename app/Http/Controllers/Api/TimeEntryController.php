<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListTimeEntriesRequest;
use App\Http\Requests\StoreTimeEntriesRequest;
use App\Http\Requests\UpdateTimeEntryRequest;
use App\Http\Resources\TimeEntryResource;
use App\Models\TimeEntry;
use App\Services\TimeEntryService;

class TimeEntryController extends Controller
{
    public function store(StoreTimeEntriesRequest $request, TimeEntryService $service)
    {
        $entries = $service->storeBatch($request->validated()['entries']);

        return TimeEntryResource::collection($entries)->response()->setStatusCode(201);
    }

    public function update(UpdateTimeEntryRequest $request, TimeEntry $entry, TimeEntryService $service)
    {
        $updated = $service->updateEntry($entry, $request->validated());

        return new TimeEntryResource($updated);
    }

    public function index(ListTimeEntriesRequest $request, TimeEntryService $service)
    {
        $paginated = $service->listPaginated($request->validated())->appends($request->query());

        return TimeEntryResource::collection($paginated);
    }
}
