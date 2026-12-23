<?php

namespace App\Http\Controllers;

use App\Models\DailyChallenge;
use App\Models\SongRequest;
use App\Support\PageMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

/** Visitors asking for songs. Anyone may send; only the panel reads. */
class SongRequestController extends Controller
{
    public function create(): Response
    {
        return inertia('Requests')->withViewData('meta', PageMeta::make('Pedir uma música', 'Faltou alguma música no jogo? Diga qual é.'));
    }

    public function store(Request $request): JsonResponse
    {
        $done = response()->json(['ok' => true]);

        // A field no person sees: whoever fills it is a robot, and is not told so.
        if ($request->filled('ref_extra')) {
            return $done;
        }

        $data = $request->validate([
            'category' => ['required', Rule::in(DailyChallenge::CATEGORIES)],
            'title' => ['required', 'string', 'max:120'],
            'detail' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:300'],
        ], [
            'title.required' => 'Escreva o nome.',
        ], [
            'category' => 'modo', 'title' => 'nome', 'detail' => 'segundo campo', 'note' => 'observação',
        ]);

        if (SongRequest::where('status', SongRequest::NEW)->count() >= SongRequest::MAX_NEW) {
            throw ValidationException::withMessages(['queue' => 'Recebemos muitos pedidos. Tente de novo outro dia.']);
        }

        SongRequest::create($data);

        return $done;
    }
}
