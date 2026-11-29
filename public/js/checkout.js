/*
 * JavaScript del checkout:
 * 1. Borrador: guarda lo que el cliente escribe en sessionStorage para que no se pierda
 *    si sale a modificar el carrito y regresa.
 *    - sessionStorage se borra al cerrar la pestaña (no deja datos en computadoras compartidas).
 *    - Nada se manda al servidor hasta que el cliente confirma el pedido.
 * 2. Muestra la dirección y el mapa solo si elige entrega a domicilio, y "¿con cuánto pagas?"
 *    solo si además paga en efectivo (con Mercado Pago no hay cambio que llevar).
 * 3. Calcula el flete según la distancia, el total con flete y el cambio en vivo.
 *    Es solo un aviso: el servidor vuelve a calcular el flete y a validar la cantidad.
 * 4. Mapa (Leaflet + OpenStreetMap): el cliente marca su casa con un clic o con
 *    "Usar mi ubicación" y se llenan los inputs hidden latitud y longitud.
 */
(function () {
    const formulario = document.getElementById('formulario-checkout');

    // Este archivo solo se carga en el checkout, pero por si acaso
    if (!formulario) {
        return;
    }

    const CLAVE = 'borrador-checkout';
    const CAMPOS = [
        'nombre_cliente', 'telefono', 'notas',
        'calle', 'numero_exterior', 'numero_interior', 'colonia', 'referencia',
        'latitud', 'longitud', 'paga_con',
    ];

    const datosDomicilio = document.getElementById('datos-domicilio');
    // Calle, número exterior y colonia: obligatorios solo con domicilio
    const camposRequeridos = datosDomicilio.querySelectorAll('[data-requerido]');
    const pagaCon = formulario.elements['paga_con'];
    const datosPagaCon = document.getElementById('datos-paga-con');
    const cambio = document.getElementById('cambio');
    const botonConfirmar = document.getElementById('boton-confirmar');

    const contenedorMapa = document.getElementById('mapa-entrega');
    const latitud = formulario.elements['latitud'];
    const longitud = formulario.elements['longitud'];
    const botonUbicacion = document.getElementById('usar-mi-ubicacion');
    const avisoUbicacion = document.getElementById('aviso-ubicacion');
    let mapa = null;
    let marcador = null;
    let ubicacionSucursal = null;
    let radioKm = null;
    let fueraDeZona = false;
    const formatoKm = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

    // Se trabaja en centavos (enteros): 0.1 + 0.2 en JavaScript da 0.30000000000000004
    const totalCentavos = Math.round(parseFloat(formulario.dataset.total) * 100);
    const formatoPesos = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });

    // Flete: mismos rangos que App\Services\CalculadoraFlete (vienen de config/tienda.php en data-flete).
    // null = todavía no marca su ubicación
    const rangosFlete = JSON.parse(formulario.dataset.flete || '[]');
    const filaFlete = document.getElementById('fila-flete');
    const fleteTexto = document.getElementById('flete-texto');
    const totalTexto = document.getElementById('total-texto');
    let fleteCentavos = null;

    /* ---------- Borrador ---------- */

    // De quién es el borrador: el id de la cuenta o "invitado" (data-cuenta del formulario).
    // Cerrar sesión no borra el sessionStorage de la pestaña: sin esto, un invitado vería
    // los datos de la cuenta que acaba de salir (o una cuenta vería los de otra).
    const cuenta = formulario.dataset.cuenta;

    // Algunos navegadores bloquean sessionStorage (por ejemplo en modo privado estricto)
    function leerBorrador() {
        try {
            const borrador = JSON.parse(sessionStorage.getItem(CLAVE)) || {};
            // Borrador de otra persona: no se usa (y se sobrescribe en cuanto escriba algo)
            return borrador.cuenta === cuenta ? borrador : {};
        } catch (error) {
            return {};
        }
    }

    function guardarBorrador() {
        const borrador = {
            cuenta: cuenta,
            tipo_entrega: formulario.elements['tipo_entrega'].value,
            metodo_pago: formulario.elements['metodo_pago'].value,
        };
        CAMPOS.forEach(function (nombre) {
            borrador[nombre] = formulario.elements[nombre].value;
        });

        try {
            sessionStorage.setItem(CLAVE, JSON.stringify(borrador));
        } catch (error) {
            // Si no se puede guardar, el formulario sigue funcionando normal
        }
    }

    /* ---------- Entrega a domicilio ---------- */

    function esDomicilio() {
        return formulario.elements['tipo_entrega'].value === 'domicilio';
    }

    function mostrarDatosDomicilio() {
        const domicilio = esDomicilio();
        datosDomicilio.classList.toggle('d-none', !domicilio);
        camposRequeridos.forEach(function (campo) {
            campo.required = domicilio;
        });

        if (domicilio) {
            crearMapa();
        }

        mostrarFormaDePago();
        mostrarTotal();
    }

    /* ---------- Forma de pago ---------- */

    function esMercadoPago() {
        return formulario.elements['metodo_pago'].value === 'mercado_pago';
    }

    function mostrarFormaDePago() {
        // "¿Con cuánto pagas?" solo a domicilio y en efectivo
        const preguntarPagaCon = esDomicilio() && !esMercadoPago();
        datosPagaCon.classList.toggle('d-none', !preguntarPagaCon);
        if (!preguntarPagaCon) {
            // Si no se pregunta, se vacía para que no se mande
            pagaCon.value = '';
            calcularCambio();
        }

        botonConfirmar.textContent = esMercadoPago()
            ? botonConfirmar.dataset.textoMercadoPago
            : botonConfirmar.dataset.textoEfectivo;
    }

    /* ---------- Flete y total ---------- */

    // Primer rango en el que cabe la distancia; más lejos que el último, se cobra el último
    function costoFlete(kilometros) {
        const rango = rangosFlete.find(function (r) { return kilometros <= r.hasta_km; })
            || rangosFlete[rangosFlete.length - 1];
        return rango ? rango.costo : 0;
    }

    // Total que va a pagar: productos + flete (solo con domicilio y si ya marcó su ubicación)
    function totalAPagarCentavos() {
        return totalCentavos + (esDomicilio() && fleteCentavos !== null ? fleteCentavos : 0);
    }

    function mostrarTotal() {
        filaFlete.classList.toggle('d-none', !esDomicilio());
        fleteTexto.textContent = fleteCentavos === null ? 'Marca tu ubicación' : formatoPesos.format(fleteCentavos / 100);
        totalTexto.textContent = formatoPesos.format(totalAPagarCentavos() / 100);
        // Validación HTML5: con cuánto paga debe alcanzar para el total con flete
        pagaCon.min = (totalAPagarCentavos() / 100).toFixed(2);
        calcularCambio();
    }

    function calcularCambio() {
        cambio.classList.remove('text-success', 'text-danger');

        if (pagaCon.value === '' || isNaN(parseFloat(pagaCon.value))) {
            cambio.textContent = '';
            return;
        }

        const pagaCentavos = Math.round(parseFloat(pagaCon.value) * 100);
        const diferencia = pagaCentavos - totalAPagarCentavos();

        if (diferencia >= 0) {
            cambio.textContent = diferencia === 0
                ? 'Pagas con el monto exacto.'
                : 'Tu cambio: ' + formatoPesos.format(diferencia / 100);
            cambio.classList.add('text-success');
        } else {
            cambio.textContent = 'Te faltan ' + formatoPesos.format(-diferencia / 100);
            cambio.classList.add('text-danger');
        }
    }

    /* ---------- Mapa ---------- */

    function avisar(texto, esError, esExito) {
        avisoUbicacion.textContent = texto;
        avisoUbicacion.classList.toggle('text-danger', esError === true);
        avisoUbicacion.classList.toggle('text-success', esExito === true);
    }

    // El mapa se crea la primera vez que se muestra: si se crea dentro de un div oculto,
    // Leaflet no sabe su tamaño y se ve cortado
    function crearMapa() {
        // L es Leaflet; si no cargó (sin internet, por ejemplo) o no hay sucursal, no hay mapa
        if (!contenedorMapa || typeof L === 'undefined') {
            return;
        }

        if (mapa) {
            mapa.invalidateSize(); // por si se ocultó y se volvió a mostrar
            return;
        }

        ubicacionSucursal = L.latLng(parseFloat(contenedorMapa.dataset.latitud), parseFloat(contenedorMapa.dataset.longitud));
        radioKm = parseFloat(contenedorMapa.dataset.radioKm);
        mapa = L.map(contenedorMapa);

        // Imágenes del mapa de OpenStreetMap; su licencia pide mostrar el crédito
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        }).addTo(mapa);

        // La sucursal con un círculo de los colores de la tienda, distinto al marcador del cliente
        // Zona de entrega: círculo con el radio de la sucursal (L.circle recibe el radio en metros).
        // interactive: false para que los clics pasen al mapa y se pueda marcar dentro del círculo
        L.circle(ubicacionSucursal, {
            radius: radioKm * 1000,
            color: '#e0701b',
            weight: 2,
            fillOpacity: 0.06,
            interactive: false,
        }).addTo(mapa);
        // Al abrir se ve toda la zona de entrega. toBounds() recibe el ancho del cuadro en metros
        // (el diámetro). No se usa getBounds() del círculo: ese necesita que el mapa ya tenga vista.
        mapa.fitBounds(ubicacionSucursal.toBounds(radioKm * 2000));

        L.circleMarker(ubicacionSucursal, { radius: 9, color: '#b5560f', fillColor: '#e0701b', fillOpacity: 1 })
            .addTo(mapa)
            .bindTooltip(contenedorMapa.dataset.sucursal);

        mapa.on('click', function (evento) {
            colocarMarcador(evento.latlng);
        });

        // Si ya había un punto (borrador u old() tras un error), se vuelve a poner
        if (latitud.value !== '' && longitud.value !== '') {
            const punto = L.latLng(parseFloat(latitud.value), parseFloat(longitud.value));
            colocarMarcador(punto);
            mapa.setView(punto, 15);
        }
    }

    function colocarMarcador(punto) {
        // wrap(): si el mapa se movió "una vuelta al mundo", deja la longitud entre -180 y 180
        punto = punto.wrap();

        if (marcador) {
            marcador.setLatLng(punto);
        } else {
            // draggable: el cliente puede arrastrarlo para ajustar
            marcador = L.marker(punto, { draggable: true, title: 'Lugar de entrega' }).addTo(mapa);
            marcador.on('dragend', function () {
                colocarMarcador(marcador.getLatLng());
            });
        }

        // 7 decimales, como la columna decimal(10, 7) de la base de datos
        latitud.value = punto.lat.toFixed(7);
        longitud.value = punto.lng.toFixed(7);

        // distanceTo() de Leaflet usa la misma fórmula de Haversine que el servidor y regresa metros.
        // Es solo un aviso: el servidor la vuelve a calcular con app/Services/CalculadoraDistancia.php
        const kilometros = ubicacionSucursal.distanceTo(punto) / 1000;
        fueraDeZona = kilometros > radioKm;

        if (fueraDeZona) {
            fleteCentavos = null;
            avisar('Estás a ' + formatoKm.format(kilometros) + ' km: no llegamos hasta ahí (entregamos hasta '
                + radioKm + ' km). Puedes elegir recoger tu pedido en la planta.', true);
        } else {
            fleteCentavos = Math.round(costoFlete(kilometros) * 100);
            avisar('Estás a ' + formatoKm.format(kilometros) + ' km de la planta: ¡sí llegamos! Flete: '
                + formatoPesos.format(fleteCentavos / 100), false, true);
        }
        mostrarTotal();

        // Los inputs hidden no disparan el evento input: se guarda a mano
        guardarBorrador();
    }

    function usarMiUbicacion() {
        if (!mapa) {
            return;
        }

        // Solo funciona en páginas seguras (https o localhost) y si el cliente da permiso
        if (!navigator.geolocation) {
            avisar('Tu navegador no puede darnos tu ubicación. Márcala con un clic en el mapa.', true);
            return;
        }

        avisar('Buscando tu ubicación...');
        navigator.geolocation.getCurrentPosition(
            function (posicion) {
                const punto = L.latLng(posicion.coords.latitude, posicion.coords.longitude);
                colocarMarcador(punto);
                mapa.setView(punto, 16);
            },
            function () {
                avisar('No pudimos obtener tu ubicación (revisa el permiso del navegador). Márcala con un clic en el mapa.', true);
            },
            { enableHighAccuracy: true, timeout: 10000 }
        );
    }

    /* ---------- Al abrir la página ---------- */

    // 1. Se llenan los campos con el borrador. Prioridades:
    //    - old() después de un error de validación (data-con-errores): gana lo que regresó el servidor.
    //    - Si no hubo error, el borrador gana sobre lo que el servidor sugiere al cliente con cuenta
    //      (nombre, teléfono y domicilio de su último pedido): es lo último que escribió.
    //    - Un campo vacío siempre se llena con el borrador.
    const borrador = leerBorrador();
    const conErrores = 'conErrores' in formulario.dataset;
    CAMPOS.forEach(function (nombre) {
        const campo = formulario.elements[nombre];
        if (borrador[nombre] && (campo.value === '' || !conErrores)) {
            campo.value = borrador[nombre];
        }
    });

    // Los radios siempre traen valor ("recoger" y "efectivo" por defecto), así que se usa el borrador
    // solo si el servidor no regresó el formulario con errores
    if (!conErrores && borrador.tipo_entrega) {
        formulario.elements['tipo_entrega'].value = borrador.tipo_entrega;
    }
    if (!conErrores && borrador.metodo_pago) {
        formulario.elements['metodo_pago'].value = borrador.metodo_pago;
    }

    mostrarDatosDomicilio();
    calcularCambio();

    // 2. Cada vez que el cliente escribe o elige algo, se actualiza la vista y se guarda el borrador
    formulario.addEventListener('change', function (evento) {
        if (evento.target.name === 'tipo_entrega') {
            mostrarDatosDomicilio();
            guardarBorrador();
        }
        if (evento.target.name === 'metodo_pago') {
            mostrarFormaDePago();
            guardarBorrador();
        }
    });
    pagaCon.addEventListener('input', calcularCambio);
    formulario.addEventListener('input', guardarBorrador);
    botonUbicacion.addEventListener('click', usarMiUbicacion);

    // 3. Al confirmar: los inputs hidden no se pueden marcar como required, así que aquí se revisa
    //    que haya un punto en el mapa (el servidor lo vuelve a validar).
    formulario.addEventListener('submit', function (evento) {
        if (esDomicilio() && mapa && (latitud.value === '' || longitud.value === '')) {
            evento.preventDefault();
            avisar('Marca en el mapa dónde te entregamos tu pedido.', true);
            contenedorMapa.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }

        // Fuera de la zona: se detiene aquí para no hacer esperar al cliente (el servidor también lo revisa)
        if (esDomicilio() && mapa && fueraDeZona) {
            evento.preventDefault();
            contenedorMapa.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }

        // Ya no hace falta el borrador. Si el servidor rechaza los datos, old() los vuelve a poner.
        try {
            sessionStorage.removeItem(CLAVE);
        } catch (error) {
            // Nada que hacer
        }
    });
})();
