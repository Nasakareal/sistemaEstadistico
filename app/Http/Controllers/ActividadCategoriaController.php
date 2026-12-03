<?php

namespace App\Http\Controllers;

use App\Models\ActividadCategoria;
use App\Models\ActividadSubcategoria;
use App\Models\FomentoCulturaVialPrograma;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ActividadCategoriaController extends Controller
{
    public function index(Request $request)
    {
        $usuario = $request->user();
        $administradorUnidadDos = $this->esAdministradorUnidadDos($usuario);
        $categorias = ActividadCategoria::query()
            ->visiblesPara($usuario)
            ->with(['subcategorias' => function ($query) use ($usuario) {
                $query->visiblesPara($usuario)->orderBy('nombre');
        }])
            ->orderBy('nombre')
            ->get();

        $fomentoSubcategorias = ActividadSubcategoria::query()
            ->visiblesPara($usuario)
            ->whereHas('categoria', function ($query) {
                $query->where('slug', 'capacitaciones');
            })
            ->whereIn('slug', [
                'taller-educacion-seguridad-vial',
                'campana-educacion-seguridad-vial',
                'capacitaciones-educacion-seguridad-vial',
                'modulos-educacion-seguridad-vial',
            ])
            ->orderBy('nombre')
            ->get();

        $fomentoProgramasPorSubcategoria = FomentoCulturaVialPrograma::query()
            ->with('subcategoria')
            ->whereIn('actividad_subcategoria_id', $fomentoSubcategorias->pluck('id'))
            ->orderBy('actividad_subcategoria_id')
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get()
            ->groupBy('actividad_subcategoria_id');

        return view('admin.settings.catalogos_actividades.index', compact(
            'categorias',
            'fomentoSubcategorias',
            'fomentoProgramasPorSubcategoria',
            'administradorUnidadDos'
        ));
    }

    public function create()
    {
        return view('admin.settings.catalogos_actividades.categorias.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'nombre' => 'required|string|max:120|unique:actividad_categorias,nombre',
            'activo' => 'nullable|boolean',
        ]);

        ActividadCategoria::create([
            'unidad_id' => $this->unidadCatalogoParaNuevaCategoria($request),
            'nombre' => $request->nombre,
            'slug' => Str::slug($request->nombre),
            'activo' => $request->has('activo') ? 1 : 0,
        ]);

        return redirect()->route('catalogos_actividades.index')->with('success', 'Categoría creada correctamente.');
    }

    public function edit(ActividadCategoria $actividadCategoria)
    {
        $this->asegurarCategoriaGestionable($actividadCategoria, request());

        return view('admin.settings.catalogos_actividades.categorias.edit', compact('actividadCategoria'));
    }

    public function update(Request $request, ActividadCategoria $actividadCategoria)
    {
        $this->asegurarCategoriaGestionable($actividadCategoria, $request);

        $request->validate([
            'nombre' => 'required|string|max:120|unique:actividad_categorias,nombre,' . $actividadCategoria->id,
            'activo' => 'nullable|boolean',
        ]);

        $actividadCategoria->update([
            'nombre' => $request->nombre,
            'slug' => Str::slug($request->nombre),
            'activo' => $request->has('activo') ? 1 : 0,
        ]);

        return redirect()->route('catalogos_actividades.index')->with('success', 'Categoría actualizada correctamente.');
    }

    public function destroy(ActividadCategoria $actividadCategoria)
    {
        $this->asegurarCategoriaGestionable($actividadCategoria, request());

        $actividadCategoria->delete();

        return redirect()->route('catalogos_actividades.index')->with('success', 'Categoría eliminada correctamente.');
    }

    private function unidadCatalogoParaNuevaCategoria(Request $request): ?int
    {
        $usuario = $request->user();

        return $this->esAdministradorUnidadDos($usuario) ? 2 : null;
    }

    private function asegurarCategoriaVisible(ActividadCategoria $categoria, Request $request): void
    {
        abort_unless($categoria->esVisiblePara($request->user()), 404);
    }

    private function asegurarCategoriaGestionable(ActividadCategoria $categoria, Request $request): void
    {
        $this->asegurarCategoriaVisible($categoria, $request);

        if ($this->esAdministradorUnidadDos($request->user())) {
            abort_unless((int) $categoria->unidad_id === 2, 403);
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
