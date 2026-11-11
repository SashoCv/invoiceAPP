<?php

namespace App\Exceptions;

use Illuminate\Http\Request;

/** Документ во заклучен период: се враќа назад со известување (toast), на секоја страница */
class PeriodLockedException extends \RuntimeException
{
    public function render(Request $request)
    {
        if ($request->expectsJson() && !$request->header('X-Inertia')) {
            return response()->json(['message' => $this->getMessage(), 'errors' => ['date' => [$this->getMessage()]]], 422);
        }

        return back()->with('error', $this->getMessage());
    }
}
