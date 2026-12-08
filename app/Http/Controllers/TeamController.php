<?php

namespace App\Http\Controllers;

use App\Models\Region;
use App\Models\Team;
use App\Simulation\MatchEngine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TeamController extends Controller
{
    public function index(): View
    {
        $regions = Region::with(['teams' => fn ($q) => $q->orderByDesc('rating')])
            ->orderByDesc('rating')
            ->get();

        return view('teams.index', [
            'regions' => $regions,
        ]);
    }

    public function updateRating(Request $request, Team $team): RedirectResponse
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:100', 'max:3000'],
        ]);

        $team->update(['rating' => (int) $validated['rating']]);

        return redirect()->route('teams.index')
            ->with('success', "Đã cập nhật rating của {$team->code} thành {$validated['rating']}.");
    }

    public function compare(Request $request): View
    {
        $regions = Region::with(['teams' => fn ($q) => $q->orderByDesc('rating')])
            ->orderByDesc('rating')
            ->get();

        $allTeams = $regions->flatMap->teams->keyBy('id');

        $teamAId = (int) $request->query('team_a', 0);
        $teamBId = (int) $request->query('team_b', 0);

        $teamA = $allTeams->get($teamAId) ?? $allTeams->firstWhere('code', 'GEN') ?? $allTeams->first();
        $teamB = $allTeams->get($teamBId) ?? $allTeams->firstWhere('code', 'BLG') ?? $allTeams->skip(1)->first();

        $probs = ($teamA && $teamB)
            ? MatchEngine::seriesProbabilities((int) $teamA->rating, (int) $teamB->rating)
            : null;

        return view('teams.compare', [
            'regions' => $regions,
            'teamA' => $teamA,
            'teamB' => $teamB,
            'probs' => $probs,
        ]);
    }
}
