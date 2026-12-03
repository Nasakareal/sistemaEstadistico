<?php

namespace App\Http\Controllers;

use App\Models\ActividadCategoria;
use App\Models\ActividadSubcategoria;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ActividadSubcategoriaController extends Controller
{
    public function create(ActividadCategoria $actividadCategoria)
    {
        $this->asegurarCategoriaVisible($actividadCategoria, request());

        return view('admin.settings.catalogos_actividades.subcategorias.create', compact('actividadCategoria'));
    }

    public function store(Request $request, ActividadCategoria $actividadCategoria)
    {
        $this->asegurarCategoriaVisible($actividadCategoria, $request);

        $request->validate([
            'nombre' => 'required|string|max:180',
            'activo' => 'nullable|boolean',
        ]);

        ActividadSubcategoria::create([
            'actividad_categoria_id' => $actividadCategoria->id,
            'unidad_id' => $this->unidadCatalogoParaNuevaSubcategoria($actividadCategoria, $request),
            'nombre' => $request->nombre,
            'slug' => Str::slug($request->nombre),
            'activo' => $request->has('activo') ? 1 : 0,
        ]);

        return redirect()->route('catalogos_actividades.index')->with('success', 'Subcategoría creada correctamente.');
    }

    public function edit(ActividadSubcategoria $actividadSubcategoria)
    {
        $this->asegurarSubcategoriaGestionable($actividadSubcategoria, request());

        return view('admin.settings.catalogos_actividades.subcategorias.edit', compact('actividadSubcategoria'));
    }

    public function update(Request $request, ActividadSubcategoria $actividadSubcategoria)
    {
        $this->asegurarSubcategoriaGestionable($actividadSubcategoria, $request);

        $request->validate([
            'nombre' => 'required|string|max:180',
            'activo' => 'nullable|boolean',
        ]);

        $actividadSubcategoria->update([
            'nombre' => $request->nombre,
            'slug' => Str::slug($request->nombre),
            'activo' => $request->has('activo') ? 1 : 0,
        ]);

        return redirect()->route('catalogos_actividades.index')->with('success', 'Subcategoría actualizada correctamente.');
    }

    public function destroy(ActividadSubcategoria $actividadSubcategoria)
    {
        $this->asegurarSubcategoriaGestionable($actividadSubcategoria, request());

        $actividadSubcategoria->delete();

        return redirect()->route('catalogos_actividades.index')->with('success', 'Subcategoría eliminada correctamente.');
    }

    private function unidadCatalogoParaNuevaSubcategoria(ActividadCategoria $categoria, Request $request): ?int
    {
        if ($categoria->unidad_id !== null) {
            return (int) $categoria->unidad_id;
        }

        $usuario = $request->user();

        return $this->esAdministradorUnidadDos($usuario) ? 2 : null;
    }

    private function asegurarCategoriaVisible(ActividadCategoria $categoria, Request $request): void
    {
        abort_unless($categoria->esVisiblePara($request->user()), 404);
    }

    private function asegurarSubcategoriaVisible(ActividadSubcategoria $subcategoria, Request $request): void
    {
        $subcategoria->loadMissing('categoria');

        abort_unless(
            $subcategoria->esVisiblePara($request->user())
                && $subcategoria->categoria
                && $subcategoria->categoria->esVisiblePara($request->user()),
            404
        );
    }

    private function asegurarSubcategoriaGestionable(ActividadSubcategoria $subcategoria, Request $request): void
    {
        $this->asegurarSubcategoriaVisible($subcategoria, $request);

        if ($this->esAdministradorUnidadDos($request->user())) {
            abort_unless((int) $subcategoria->unidad_id === 2, 403);
        }
    }

    private function esAdministradorUnidadDos($usuario): bool
    {
        return $usuario
            && method_exists($usuario, 'isAdministrador')
            && $usuario->isAdministrador()
            && (int) $usuario->unidad_id === 2;
    }
}
