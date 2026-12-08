<?php

namespace App\Http\Controllers;

use App\Models\Player;
use App\Models\Region;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlayerController extends Controller
{
    public function index(Request $request): View
    {
        $regions = Region::with(['teams' => fn ($q) => $q->withCount('players')->orderByDesc('rating')])
            ->orderByDesc('rating')
            ->get();

        $allTeams = $regions->flatMap->teams->keyBy('id');
        $teamId = (int) $request->query('team_id', 0);
        $selectedTeam = $allTeams->get($teamId) ?? $allTeams->firstWhere('code', 'T1') ?? $allTeams->first();

        $players = collect();
        if ($selectedTeam) {
            $players = Player::where('team_id', $selectedTeam->id)
                ->orderByDesc('is_starter')
                ->orderByRaw("CASE role WHEN 'TOP' THEN 1 WHEN 'JUNGLE' THEN 2 WHEN 'MID' THEN 3 WHEN 'ADC' THEN 4 WHEN 'SUPPORT' THEN 5 ELSE 6 END")
                ->orderBy('nickname')
                ->get();
        }

        return view('players.index', [
            'regions' => $regions,
            'selectedTeam' => $selectedTeam,
            'players' => $players,
            'roles' => Player::ROLES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'nickname' => [
                'required',
                'string',
                'max:40',
                Rule::unique('players', 'nickname')->where('team_id', $request->input('team_id')),
            ],
            'full_name' => ['nullable', 'string', 'max:80'],
            'role' => ['required', Rule::in(Player::ROLES)],
            'is_starter' => ['nullable', 'boolean'],
        ]);

        Player::create([
            'team_id' => (int) $validated['team_id'],
            'nickname' => trim($validated['nickname']),
            'full_name' => isset($validated['full_name']) && trim($validated['full_name']) !== '' ? trim($validated['full_name']) : null,
            'role' => $validated['role'],
            'is_starter' => $request->boolean('is_starter'),
        ]);

        return redirect()->route('players.index', ['team_id' => $validated['team_id']])
            ->with('success', "Đã thêm tuyển thủ {$validated['nickname']}.");
    }

    public function update(Request $request, Player $player): RedirectResponse
    {
        $validated = $request->validate([
            'nickname' => [
                'required',
                'string',
                'max:40',
                Rule::unique('players', 'nickname')
                    ->where('team_id', $player->team_id)
                    ->ignore($player->id),
            ],
            'full_name' => ['nullable', 'string', 'max:80'],
            'role' => ['required', Rule::in(Player::ROLES)],
            'is_starter' => ['nullable', 'boolean'],
        ]);

        $player->update([
            'nickname' => trim($validated['nickname']),
            'full_name' => isset($validated['full_name']) && trim($validated['full_name']) !== '' ? trim($validated['full_name']) : null,
            'role' => $validated['role'],
            'is_starter' => $request->boolean('is_starter'),
        ]);

        return redirect()->route('players.index', ['team_id' => $player->team_id])
            ->with('success', "Đã cập nhật tuyển thủ {$player->nickname}.");
    }

    public function destroy(Player $player): RedirectResponse
    {
        $teamId = $player->team_id;
        $nick = $player->nickname;
        $player->delete();

        return redirect()->route('players.index', ['team_id' => $teamId])
            ->with('success', "Đã xóa tuyển thủ {$nick}.");
    }
}
