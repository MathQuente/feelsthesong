<?php

namespace App\Http\Controllers;

use App\Models\DailyChallenge;
use App\Models\Room;
use App\Models\RoomPlayer;
use App\Support\GenreGroups;
use App\Support\PageMeta;
use App\Support\RoomEngine;
use App\Support\RoomView;
use App\Support\RoundJudge;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Response;

/** Multiplayer rooms. Players have no account: the session remembers who they are. */
class RoomController extends Controller
{
    private const PAGE = 20;

    private const LAST_PAGE = 10;

    private const NICKNAME = ['required', 'string', 'min:2', 'max:20'];

    public function __construct(private readonly RoomEngine $engine, private readonly RoomView $view) {}

    public function index(Request $request): Response
    {
        $theme = $request->string('tema')->value();
        $page = max(1, min(self::LAST_PAGE, $request->integer('pagina', 1)));
        $limit = self::PAGE * $page;
        $online = fn ($players) => $players->whereNull('left_at')->whereNull('kicked_at')
            ->where('last_seen_at', '>=', now()->subSeconds(RoomPlayer::ONLINE));

        $rooms = Room::where('visibility', 'public')
            ->whereHas('players', $online)
            ->whereHas('seated', null, '<', Room::SEATS)
            ->with('seated')
            ->latest('id')
            ->limit($limit + 1)
            ->get();

        return inertia('Rooms/Index', [
            'rooms' => $rooms->take($limit)->map(fn (Room $room) => [
                'code' => $room->code,
                'name' => RoomView::name($room, $room->seated->firstWhere('id', $room->host_player_id)),
                'category' => $room->category,
                'genre' => $room->genre ? GenreGroups::ALL[$room->genre]['label'] : null,
                'rounds' => $room->rounds,
                'seconds' => $room->round_seconds,
                'round' => $room->status === Room::PLAYING ? $room->current_round : null,
                'players' => $room->seated->count(),
            ])->values(),
            'more' => $rooms->count() > $limit && $page < self::LAST_PAGE,
            'category' => in_array($theme, DailyChallenge::CATEGORIES, true) ? $theme : DailyChallenge::GENERAL,
            'genres' => GenreGroups::options(null),
        ])->withViewData('meta', PageMeta::make('Salas', 'Crie uma sala e dispute com seus amigos quem adivinha primeiro.', 'sala'));
    }

    public function store(Request $request): JsonResponse
    {
        // Checked together, so every mistake of the form shows at once.
        $data = $request->validate(['nickname' => self::NICKNAME] + $this->optionRules());
        $room = $this->engine->create($this->options($data), $this->key($request), $data['nickname']);

        return response()->json(['code' => $room->code], 201);
    }

    public function show(string $code): Response
    {
        $room = Room::with('seated')->where('code', Str::upper($code))->first();

        return inertia('Rooms/Show', [
            'code' => Str::upper($code),
            'found' => $room !== null,
            'genres' => GenreGroups::options($room?->genre),
        ])->withViewData('meta', PageMeta::room($room));
    }

    public function state(Request $request, string $code): JsonResponse
    {
        return $this->respond($request, $code);
    }

    public function join(Request $request, string $code): JsonResponse
    {
        $nickname = $request->validate(['nickname' => self::NICKNAME])['nickname'];
        $key = $this->key($request);

        return $this->respond($request, $code, fn (Room $room, ?RoomPlayer $me) => $this->engine->join($room, $me, $key, $nickname));
    }

    public function settings(Request $request, string $code): JsonResponse
    {
        $options = $this->options($request->validate($this->optionRules()));

        return $this->respond($request, $code, fn (Room $room, ?RoomPlayer $me) => $this->engine->configure($room, $me, $options));
    }

    public function start(Request $request, string $code): JsonResponse
    {
        return $this->respond($request, $code, $this->engine->start(...));
    }

    public function guess(Request $request, string $code): JsonResponse
    {
        $data = $request->validate([
            'guess' => ['present', ...RoundJudge::RULES['guesses.*']],
            'round' => ['required', 'integer'],
        ]);

        return $this->respond($request, $code, fn (Room $room, ?RoomPlayer $me) => $this->engine->guess($room, $me, (int) $data['round'], $data['guess']));
    }

    public function leave(Request $request, string $code): JsonResponse
    {
        return $this->respond($request, $code, $this->engine->leave(...));
    }

    public function kick(Request $request, string $code): JsonResponse
    {
        $player = (int) $request->validate(['player' => ['required', 'integer']])['player'];

        return $this->respond($request, $code, fn (Room $room, ?RoomPlayer $me) => $this->engine->kick($room, $me, $player));
    }

    public function rematch(Request $request, string $code): JsonResponse
    {
        return $this->respond($request, $code, $this->engine->rematch(...));
    }

    /** @return array<string, list<mixed>> */
    private function optionRules(): array
    {
        return [
            'visibility' => ['required', Rule::in(['public', 'private'])],
            'category' => ['required', Rule::in(DailyChallenge::CATEGORIES)],
            'genre' => ['nullable', Rule::in(array_keys(GenreGroups::ALL))],
            'rounds' => ['required', 'integer', Rule::in([5, 10, 15])],
            'seconds' => ['required', 'integer', Rule::in([45, 60, 90])],
        ];
    }

    /**
     * @param  array<string, mixed>  $data  Already checked against `optionRules`.
     * @return array{visibility: string, category: string, genre: string|null, rounds: int, seconds: int}
     */
    private function options(array $data): array
    {
        return [
            'visibility' => $data['visibility'],
            'category' => $data['category'],
            'genre' => $data['category'] === DailyChallenge::GENERAL ? ($data['genre'] ?? null) : null,
            'rounds' => (int) $data['rounds'],
            'seconds' => (int) $data['seconds'],
        ];
    }

    private function respond(Request $request, string $code, ?Closure $action = null): JsonResponse
    {
        $room = Room::where('code', Str::upper($code))->firstOrFail();
        $key = $request->session()->get('player_key');

        // The last player leaving closes the room.
        $open = $this->engine->handle($room, $key, $action);

        return response()->json($open ? $this->view->for($room, $this->engine->player($room, $key)) : null);
    }

    private function key(Request $request): string
    {
        if (! $request->session()->has('player_key')) {
            $request->session()->put('player_key', Str::random(40));
        }

        return $request->session()->get('player_key');
    }
}
