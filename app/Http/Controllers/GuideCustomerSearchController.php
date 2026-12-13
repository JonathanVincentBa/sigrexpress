<?php

namespace App\Http\Controllers;

use App\Models\Persona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GuideCustomerSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'term' => ['nullable', 'string', 'max:150'],
        ]);
        $term = trim((string) ($validated['term'] ?? ''));

        if (mb_strlen($term) < 2) {
            return response()->json([
                'results' => [],
                'pagination' => ['more' => false],
            ]);
        }

        $supportsFullText = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
        $searchByDni = $supportsFullText && ctype_digit($term);

        $query = Persona::query()
            ->select(['id_persona', 'nombre', 'num_dni'])
            ->where('tipo_persona', 'C')
            ->where('estado', '1');

        if (! $supportsFullText) {
            $query->where(function ($query) use ($term): void {
                $query->where('nombre', 'like', "%{$term}%")
                    ->orWhere('num_dni', 'like', "%{$term}%");
            });
        } elseif ($searchByDni) {
            $query->where('num_dni', 'like', "{$term}%");
        } else {
            $searchTerms = preg_split('/[^\p{L}\p{N}]+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $fullTextSearch = collect($searchTerms)
                ->filter(fn (string $word): bool => mb_strlen($word) >= 3)
                ->map(fn (string $word): string => "+{$word}*")
                ->implode(' ');

            if ($fullTextSearch === '') {
                $query->where('nombre', 'like', "{$term}%");
            } else {
                $query->whereFullText('nombre', $fullTextSearch, ['mode' => 'boolean']);
            }
        }

        $matches = $query
            ->orderBy($searchByDni ? 'num_dni' : 'nombre')
            ->limit(31)
            ->get();

        return response()->json([
            'results' => $matches->take(30)
                ->map(fn (Persona $person): array => [
                    'id' => (string) $person->id_persona,
                    'text' => "{$person->nombre} · {$person->num_dni}",
                ])
                ->values(),
            'pagination' => ['more' => $matches->count() > 30],
        ]);
    }
}
