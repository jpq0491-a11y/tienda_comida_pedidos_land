{{-- Campos compartidos por crear y editar; $producto es nuevo (crear) o el existente (editar) --}}
<div class="mb-3">
    <label for="categoria_id" class="form-label">Categoría</label>
    <select id="categoria_id" name="categoria_id" class="form-select @error('categoria_id') is-invalid @enderror" required>
        <option value="">Elige una categoría</option>
        @foreach ($categorias as $categoria)
            <option value="{{ $categoria->id }}" @selected(old('categoria_id', $producto->categoria_id) == $categoria->id)>
                {{ $categoria->nombre }}
            </option>
        @endforeach
    </select>
    @error('categoria_id')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>

<div class="mb-3">
    <label for="nombre" class="form-label">Nombre</label>
    <input type="text" id="nombre" name="nombre" class="form-control @error('nombre') is-invalid @enderror"
        value="{{ old('nombre', $producto->nombre) }}" maxlength="100" required>
    @error('nombre')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>

<div class="mb-3">
    <label for="descripcion" class="form-label">Descripción <span class="text-muted">(opcional)</span></label>
    <textarea id="descripcion" name="descripcion" rows="3" maxlength="500"
        class="form-control @error('descripcion') is-invalid @enderror">{{ old('descripcion', $producto->descripcion) }}</textarea>
    @error('descripcion')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>

<div class="row g-3 mb-3">
    <div class="col-sm-7">
        <label for="precio" class="form-label">Precio</label>
        <div class="input-group has-validation">
            <span class="input-group-text">$</span>
            <input type="number" id="precio" name="precio" class="form-control @error('precio') is-invalid @enderror"
                value="{{ old('precio', $producto->precio) }}" min="0.01" max="99999.99" step="0.01" required>
            @error('precio')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </div>
    <div class="col-sm-5">
        {{-- El precio es por UNA unidad: por pieza, por m² o por tonelada --}}
        <label for="unidad" class="form-label">Unidad de venta</label>
        <select id="unidad" name="unidad" class="form-select @error('unidad') is-invalid @enderror" required>
            @foreach (App\Models\Producto::UNIDADES as $clave => $texto)
                {{-- Un producto nuevo todavía no tiene unidad: se propone "pieza" --}}
                <option value="{{ $clave }}" @selected(old('unidad', $producto->unidad ?? 'pieza') === $clave)>
                    Por {{ $texto }}
                </option>
            @endforeach
        </select>
        @error('unidad')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>

<div class="mb-3">
    <label for="imagen" class="form-label">Imagen <span class="text-muted">(opcional)</span></label>
    @if ($producto->imagen)
        {{-- Vista previa de la imagen actual (solo al editar) --}}
        <div class="mb-2">
            <img src="{{ Storage::url($producto->imagen) }}" alt="Imagen actual de {{ $producto->nombre }}"
                class="img-thumbnail" style="max-width: 200px; max-height: 200px;">
        </div>
    @endif
    {{-- accept solo filtra el selector del navegador; la validación real está en el Form Request --}}
    <input type="file" id="imagen" name="imagen" accept=".jpg,.jpeg,.png,.webp"
        class="form-control @error('imagen') is-invalid @enderror">
    <div class="form-text">
        JPG, PNG o WEBP, máximo 2 MB.
        @if ($producto->imagen)
            Si eliges otra, reemplaza a la actual.
        @endif
    </div>
    @error('imagen')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>

<div class="mb-3">
    <label for="etiquetas" class="form-label">Etiquetas <span class="text-muted">(opcional)</span></label>
    {{-- name="etiquetas[]": los corchetes hacen que lleguen como arreglo --}}
    <select id="etiquetas" name="etiquetas[]" multiple size="{{ max(3, min($etiquetas->count(), 6)) }}"
        class="form-select @error('etiquetas') is-invalid @enderror @error('etiquetas.*') is-invalid @enderror">
        @foreach ($etiquetas as $etiqueta)
            {{-- Si la validación falla se usan las que se habían elegido (old); si no, las que ya tiene el producto --}}
            <option value="{{ $etiqueta->id }}"
                @selected(in_array($etiqueta->id, old('etiquetas', $producto->etiquetas->pluck('id')->all())))>
                {{ $etiqueta->descripcion }}
            </option>
        @endforeach
    </select>
    <div class="form-text">Mantén presionada la tecla Ctrl (Cmd en Mac) para elegir varias o quitar una.</div>
    @error('etiquetas')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
    @error('etiquetas.*')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>

<div class="form-check mb-3">
    {{-- Si la casilla no se marca, el navegador no la envía; el campo oculto manda 0 en ese caso --}}
    <input type="hidden" name="disponible" value="0">
    <input type="checkbox" id="disponible" name="disponible" value="1" class="form-check-input"
        @checked(old('disponible', $producto->disponible))>
    <label for="disponible" class="form-check-label">Disponible para venta</label>
</div>
