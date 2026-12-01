<?php

namespace App\Http\Controllers;

use App\Http\Resources\ReadingResource;
use App\Models\Reading;
use App\Models\Sensor;
use Illuminate\Http\Request;

class ReadingController extends Controller
{
    public function index(Request $request, Sensor $sensor)
    {
        $this->authorize('viewAny', Reading::class);

        $request->validate(['from' => 'sometimes|date', 'to' => 'sometimes|date', 'per_page' => 'sometimes|integer|min:1|max:100']);

        return ReadingResource::collection(
            $sensor->readings()
                ->when($request->filled('from'), fn ($q) => $q->where('recorded_at', '>=', $request->date('from')->utc()))
                ->when($request->filled('to'), fn ($q) => $q->where('recorded_at', '<=', $request->date('to')->utc()))
                ->orderByDesc('recorded_at')
                ->paginate($this->perPage($request))
        );
    }
}
