<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\CreateFavoritoRequest;
use App\Http\Traits\ApiResponse;
use App\Models\Favorito;
use Illuminate\Support\Facades\Gate;

class ClientFavoritoController extends Controller
{
    use ApiResponse;

    public function index()
    {
        return $this->success(
            'Favoritos consultados correctamente.',
            Favorito::where('user_id', auth()->id())->with('servicio')
                ->orderByDesc('created_at')->get()
        );
    }

    public function store(CreateFavoritoRequest $request)
    {
        $favorito = Favorito::firstOrCreate(
            [
                'user_id' => auth()->id(),
                'catalogo_id' => $request->validated('catalogo_id'),
            ],
            []
        );

        return $this->success(
            $favorito->wasRecentlyCreated ? 'Favorito agregado correctamente.' : 'El servicio ya está en favoritos.',
            $favorito->load('servicio'),
            $favorito->wasRecentlyCreated ? 201 : 200
        );
    }

    public function destroy($id)
    {
        if ($invalido = $this->idInvalido($id)) {
            return $invalido;
        }

        $favorito = Favorito::find($id);
        if (! $favorito) {
            return $this->notFound('El favorito solicitado no existe.');
        }
        Gate::authorize('delete', $favorito);
        $favorito->delete();

        return $this->success('Favorito eliminado correctamente.');
    }
}
