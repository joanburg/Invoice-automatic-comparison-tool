const input = document.getElementById("pdf");
const nombre = document.getElementById("nombreArchivo");
const form = document.getElementById("formPdf");
// let numSeguimiento = null; // COMPARACION MANUAL DESCARTADA (ver bloque comentado abajo)

input.addEventListener("change", function(){

    if(this.files.length > 0){

        nombre.textContent = this.files[0].name;
        form.submit();

    }
});

// Cerrar el modal de documentación al hacer clic fuera de él
const modalDoc = document.getElementById("miModal");
if (modalDoc) {
    modalDoc.addEventListener("click", function(e) {
        if (e.target !== modalDoc) return;
        const r = modalDoc.getBoundingClientRect();
        const dentro = e.clientX >= r.left && e.clientX <= r.right &&
                       e.clientY >= r.top  && e.clientY <= r.bottom;
        if (!dentro) {
            modalDoc.close();
        }
    });
}

  let items = [];
  let nextId = 1;

  function format(n) {
    return n.toLocaleString('es-ES', {minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
  }

  function formatKg(n) {
    if (n === null || n === undefined) return "N/D";
    return Number(n).toLocaleString('es-ES', {minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' kg';
  }
  
  function escHtml(s) {
    return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }

  // ===================================================================================
  // PARTE DE COMPARACION MANUAL DESCARTADA
  // Este bloque depende de los elementos (#numSeg, #peso, #ancho, #selector, etc.) que
  // se comentaron en view.php. Como el listener de #numSeg era codigo top-level, al ser
  // null lanzaba un TypeError que abortaba el script y ya no se construia la tabla
  // automatica. Se comenta entero para tener acceso fácil a él si se quiere recuperar.
  // ===================================================================================
  /*
  function buscarEnBaseDatos() {
    numSeguimiento = document.getElementById("numSeg").value;
    enviarNumSegAPHP();
  }

  //Atajo enter
  document.getElementById("numSeg").addEventListener("keydown", function(e) {
    if (e.key === "Enter") {
        e.preventDefault();
        buscarEnBaseDatos();
    }
});

function enviarNumSegAPHP() {
    const errBox = document.getElementById("err-msg");
    errBox.textContent = "";

    if (!numSeguimiento || numSeguimiento.trim() === "") {
        errBox.textContent = "Introduce un número de seguimiento.";
        return;
    }

    fetch(window.location.href, {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "numSeguimiento=" + encodeURIComponent(numSeguimiento)
    })
    .then(response => response.json())
    .then(respuesta => {
        console.log("Respuesta:", respuesta);
        const data = respuesta.data;

        if (!data || data.error) {
            errBox.textContent = (data && data.mensaje) || "No se ha encontrado el envío.";
            limpiarCampos();
            document.getElementById("textoResultado").textContent = "";
            return;
        }

        rellenarCampos(data.datos);

        document.getElementById("textoResultado").innerHTML = data.mensajeResultado;
    })
    .catch(error => {
        console.error("Error:", error);
        errBox.textContent = "Ha ocurrido un error al consultar el envío.";
    });
}

function rellenarCampos(datos) {
    document.getElementById("peso").value  = datos.medida_peso  ?? "";
    document.getElementById("ancho").value = datos.medida_ancho ?? "";
    document.getElementById("alto").value  = datos.medida_alto  ?? "";
    document.getElementById("hondo").value = datos.medida_hondo ?? "";
    document.getElementById("numSegCargado").value = datos.num_seguimiento ?? "";
    document.getElementById("precioPrecalc").value = datos.precio_envio ?? "";
    if (datos.agencia) {
        document.getElementById("selector").value = datos.agencia.toLowerCase();
    }
}

function limpiarCampos() {
    ["peso", "ancho", "alto", "hondo"].forEach(id => {
        document.getElementById(id).value = "";
    });
}
  */
  // ===== FIN PARTE DE COMPARACION MANUAL DESCARTADA =====

function agregarComparacion({
    seguimiento,
    agencia,
    codigoAgencia,
    precioBD,
    precioFactura,
    coincide,
    altoBD,
    anchoBD,
    hondoBD,
    volumenBD,
    volumenFactura,
    pesoBD,
    pesoBDPorBultos,
    pesoFactura,
    pesoVolNum,
    pesoVolPorBultos,
    cobradoPor,
    bultosBD,
    bultosFactura,
    diferencia,
    idOrder,
    combustiblePct,
    combustibleOrigen
}) {
    const tbody = document.querySelector("#tablaComparaciones tbody");

    const fila = document.createElement("tr");

    // diferencia = precioBD - precioFactura.
    //   > 0: predijimos de más, se factura menos -> a NUESTRO FAVOR
    //   < 0: se factura de más de lo previsto    -> a NUESTRA CONTRA
    const difNum = Number(diferencia) || 0;
    const claseDif = difNum > 0 ? "dif-favor" : (difNum < 0 ? "dif-contra" : "");
    const difStr = (difNum > 0 ? "+" : "") + format(difNum);
    
    let coincideTexto;
    if (coincide) {
        coincideTexto = "✅ Sí";
    } else if (difNum > 0) {
        coincideTexto = "❌ No · a nuestro favor";
    } else if (difNum < 0) {
        coincideTexto = "❌ No · a nuestra contra";
    } else {
        coincideTexto = "❌ No";
    }

    let volumenTexto = volumenBD + "";

    for(let i = 0; i < altoBD.length; i++) {
        volumenTexto += "\n(Bulto " + (i + 1) + ": alto: " + altoBD[i] + " cm, ancho: " + anchoBD[i] + " cm, hondo: " + hondoBD[i] +" cm)";
    }

    if(pesoBDPorBultos.length > 1) {

    for(let i = 0; i < pesoBDPorBultos.length; i++) {
        pesoBD += "\n(Bulto " + (i + 1) + ": " + formatKg(pesoBDPorBultos[i]) + ")";
    }

    }

    // Se cobra por peso volumétrico o real (según nuestros factores por agencia).
    // El backend nos manda cobradoPor ('volumetrico' | 'real' | null) y el peso
    // volumétrico calculado; lo mostramos entre paréntesis como referencia.
    let cobradoTexto;
    if (cobradoPor === "volumetrico") {
        cobradoTexto = `Volumétrico (${formatKg(pesoVolNum)})`;
    } else if (cobradoPor === "real") {
        cobradoTexto = `Real (peso vol. = ${formatKg(pesoVolNum)})`;
    } else {
        cobradoTexto = "N/D";
    }

    if(pesoVolPorBultos.length > 1) {

    for(let i = 0; i < pesoVolPorBultos.length; i++) {
        cobradoTexto += "\n(Bulto " + (i + 1) + ": "  + formatKg(pesoVolPorBultos[i]) +")";
    }
    }

    // % de combustible con el que se calculó el precio de BD. NO es el que aplicó la
    // agencia en la factura: es el nuestro, y por eso ayuda a explicar la desviación.
    // El origen dice de dónde salió; 'anterior', 'default' y 'constante' significan que
    // ese % probablemente NO era el vigente para la fecha del envío.
    const ORIGEN_COMBUSTIBLE = {
        exacto:    { etiqueta: "exacto",      ayuda: "Había dato del transportista para la fecha del envío." },
        anterior:  { etiqueta: "arrastrado",  ayuda: "El periodo más reciente ya había caducado: se arrastró el % anterior. Puede no ser el que aplicó la agencia." },
        default:   { etiqueta: "por defecto", ayuda: "No teníamos el % de ese transportista para esa fecha: se usó el 15,5 % por defecto." },
        constante: { etiqueta: "constante",   ayuda: "Envío anterior a que el cálculo consultase el % real por transportista (o creado por una vía que no guarda la tarifa). Se calculó con el 15,5 % fijo de configuración." }
    };
    const pctNum = Number(combustiblePct);
    const infoOrigen = ORIGEN_COMBUSTIBLE[combustibleOrigen]
        || (combustibleOrigen ? { etiqueta: String(combustibleOrigen), ayuda: "Origen no reconocido por la aplicación." } : null);
    let combustibleTexto;
    if (Number.isFinite(pctNum)) {
        combustibleTexto = pctNum.toFixed(2).replace(".", ",") + " %";
        combustibleTexto += " (" + (infoOrigen ? infoOrigen.etiqueta : "sin identificar") + ")";
    } else {
        combustibleTexto = "N/D";
    }
    const combustibleAyuda = infoOrigen ? ` title="${escHtml(infoOrigen.ayuda)}"` : "";

    // Enlace al pedido. Si no tenemos un id_order válido, no mostramos. Se abre en una pestaña nueva.
    const idOrderNum = Number(idOrder);
    const celdaProductos = (Number.isInteger(idOrderNum) && idOrderNum > 0)
        ? `<a class="btn-ver-productos" href="enlace_anonimizado=${idOrderNum}" target="_blank" rel="noopener">Ver productos</a>`
        : "—";

    fila.innerHTML = `
        <td>${escHtml(String(seguimiento))}</td>
        <td>${escHtml(String(agencia))}</td>
        <td>${escHtml(String(codigoAgencia))}</td>
        <td>${precioBD}</td>
        <td>${precioFactura}</td>
        <td class="${claseDif}">${difStr}</td>
        <td class="${coincide ? "" : claseDif}">${coincideTexto}</td>
        <td>${bultosBD}</td>
        <td>${volumenTexto}</td>
        <td>${pesoBD}</td>
        <td>${cobradoTexto}</td>
        <td${combustibleAyuda}>${escHtml(combustibleTexto)}</td>
        <td>${bultosFactura}</td>
        <td>${volumenFactura}</td>
        <td>${pesoFactura}</td>
        <td>${celdaProductos}</td>
    `;

    tbody.appendChild(fila);
}

// Rellenado automático de la tabla al subir una factura.
// El backend deja en window.comparacionesAuto todas las comparaciones de los
// números de seguimiento encontrados en el PDF; aquí las volcamos a la tabla
// y mostramos la valoración general de las diferencias de precio.
(function () {
    cargarTodosLosEnvios();
    valorarDiferenciaTotal();
})();

// Destaca el último botón de filtro pulsado, para saber en todo momento qué tabla se está viendo.
const botonesFiltro = document.querySelectorAll(".botonFiltro");
botonesFiltro.forEach(boton => {
    boton.addEventListener("click", function () {
        botonesFiltro.forEach(b => b.classList.remove("activo"));
        this.classList.add("activo");
    });
});
if (botonesFiltro.length > 0) {
    botonesFiltro[0].classList.add("activo");
}

// Comparador por defecto: ordena de menor a mayor diferencia (precioBD - precioFactura),
// SIN valor absoluto, así los más negativos (facturado por encima de lo previsto =
// más pérdidas) quedan arriba.
function porDiferencia(a, b) {
    return Number(a.diferencia) - Number(b.diferencia);
}

// Rellena la tabla con las comparaciones que pasan `filtro`. Todas las tablas se
// ordenan por defecto por diferencia de precio; se puede pasar otro comparador en
// `ordenar` para sobrescribir ese criterio.
function cargarTabla(filtro, ordenar) {
    const tbody = document.querySelector("#tablaComparaciones tbody");
    tbody.innerHTML = "";
    let elementosTabla = 0;

    if (!Array.isArray(window.comparacionesAuto)) return;

    let filas = window.comparacionesAuto.filter(filtro);
    filas = filas.slice().sort(ordenar || porDiferencia);
    filas.forEach(comp => {agregarComparacion(comp);
                           elementosTabla++;});

    let elementosTotales = document.getElementById("elementosTotales");
    let informacionExtra = document.getElementById("informacionExtra");
    elementosTotales.textContent = "Envíos en esta tabla: " + elementosTabla + ".";
    informacionExtra.textContent = " Salen ordenados de arriba a abajo de menor a mayor diferencia entre precios. (más arriba = más pérdidas respecto a nuestra predicción). Los envíos que no se han registrado en nuestra base de datos no aparecen en la tabla. Aquellos envíos cuyo precio ha sido precalculado como 0 NO aparecen tampoco excepto en la tabla que los muestra explícitamente. Tampoco se tienen en cuenta para el balance global.";
}


function cargarTodosLosEnvios() {
    cargarTabla(comp => !mismoValor(comp.precioBDNum, 0));
}

function cargarTodosLosEnvios2() {
    cargarTabla(() => true);
}

function cargarEnviosCorrectos() {
    cargarTabla(comp => comp.coincide &&
        !mismoValor(comp.precioBDNum, 0));
}

// "Todo correcto": precio, peso, bultos y volumen coinciden.
// El volumen es opcional: si la factura no trae volumen (volumenFacturaNum === null)
// no se tiene en cuenta para clasificar el envío como correcto.
function cargarTodoCorrecto() {
    cargarTabla(comp => {
        const volumenOk = comp.volumenFacturaNum === null ||
            mismoValor(comp.volumenBDNum, comp.volumenFacturaNum);
        return comp.coincide &&
            volumenOk &&
            (mismoValor(comp.pesoBDNum, comp.pesoFacturaNum) || casiMismoValor(comp.pesoVolNum, comp.pesoFacturaNum))&&
            mismoValor(comp.bultosBDNum, comp.bultosFacturaNum) &&
            !mismoValor(comp.precioBDNum, 0);
    });
}

function mismoValor(a, b) {
    if (a === null || a === undefined || b === null || b === undefined) return false;
    return Math.round(a * 100) === Math.round(b * 100);
}

function casiMismoValor(a, b) {
    if (a === null || a === undefined || b === null || b === undefined) return false;
    return Math.abs(Math.round(a * 100) - Math.round(b * 100)) < a * 0.05;
}

function cargarPrecioYPesoDistintos() {
    cargarTabla(comp =>
        !comp.coincide &&
        !mismoValor(comp.pesoBDNum, comp.pesoFacturaNum) &&
        !casiMismoValor(comp.pesoVolNum, comp.pesoFacturaNum) &&
        !mismoValor(comp.precioBDNum, 0)
    );
}

function cargarPrecioYVolumenDistintos() {
    cargarTabla(comp =>
        !comp.coincide &&
        comp.volumenFacturaNum !== null &&
        !mismoValor(comp.volumenBDNum, comp.volumenFacturaNum) &&
        !casiMismoValor(comp.pesoVolNum, comp.pesoFacturaNum) &&
        !mismoValor(comp.precioBDNum, 0)
    );
}

function cargarPrecioDistintoVolumenIgual() {
    cargarTabla(comp =>
        !comp.coincide &&
        mismoValor(comp.volumenBDNum, comp.volumenFacturaNum) &&
        !mismoValor(comp.precioBDNum, 0)
    );
}

function cargarPesoYVolumenIgual() {
    cargarTabla(comp =>
        mismoValor(comp.volumenBDNum, comp.volumenFacturaNum) &&
        (mismoValor(comp.pesoBDNum, comp.pesoFacturaNum) || casiMismoValor(comp.pesoVolNum, comp.pesoFacturaNum)) &&
        !mismoValor(comp.precioBDNum, 0)
    );
}



function cargarPrecioDistintoPesoIgual() {
    // "Precio distinto" = que la columna coincide sea "No". Usamos comp.coincide
    // (que aplica el margen del 6% del backend) en vez de comparar los importes
    // de forma exacta; si no, entrarían envíos con precios casi iguales cuya
    // columna coincide es "Sí".
    cargarTabla(comp =>
        !comp.coincide &&
        (mismoValor(comp.pesoBDNum, comp.pesoFacturaNum) || casiMismoValor(comp.pesoVolNum, comp.pesoFacturaNum)) &&
        !mismoValor(comp.precioBDNum, 0)
    );
}

function cargarSoloMultibulto() {
    cargarTabla(comp =>
        (comp.bultosBDNum > 1 || comp.bultosFacturaNum >1)
    );
}

// Valoración general del conjunto: suma de todas las diferencias de precio.
// diferencia = precioBD - precioFactura, así que la suma es (lo predicho − lo
// facturado): positivo => pagamos menos de lo previsto; negativo => pagamos más.
function valorarDiferenciaTotal() {
    const info        = document.getElementById("diferenciaTotalInfo");
    const valorTotal  = document.getElementById("diferenciaTotalValor");
    const valorFavor  = document.getElementById("diferenciaFavor");
    const valorContra = document.getElementById("diferenciaContra");

    if (!info) return;

    if (!Array.isArray(window.comparacionesAuto) || window.comparacionesAuto.length === 0) {
        info.textContent = "";
        [valorTotal, valorFavor, valorContra].forEach(el => { if (el) el.textContent = "—"; });
        return;
    }

    let difFavor = 0;
    let difContra = 0;
    window.comparacionesAuto.forEach(comp => {
        // Los envíos con precio precalculado 0 no cuentan para el balance global
        if (mismoValor(comp.precioBDNum, 0)) return;
        const d = Number(comp.diferencia) || 0;
        if (d > 0) difFavor += d;
        else if (d < 0) difContra += d;
    });

    const difTotal = difFavor + difContra;

    // Rellenamos las tarjetas. Favor con "+" explícito; contra ya sale negativo.
    if (valorFavor)  valorFavor.textContent  = "+" + format(difFavor);
    if (valorContra) valorContra.textContent = format(difContra);
    if (valorTotal) {
        valorTotal.textContent = (difTotal > 0 ? "+" : "") + format(difTotal);
        valorTotal.classList.remove("es-favor", "es-contra");
        if (difTotal > 0) valorTotal.classList.add("es-favor");
        else if (difTotal < 0) valorTotal.classList.add("es-contra");
    }

    if (difTotal > 0) {
        info.textContent = "En conjunto el balance es a NUESTRO FAVOR: gastamos menos de lo que predecimos.";
    } else if (difTotal < 0) {
        info.textContent = "En conjunto el balance es a NUESTRA CONTRA: gastamos más de lo que predecimos (puede merecer la pena reclamar, asumiendo que nuestros cálculos son correctos).";
    } else {
        info.textContent = "En conjunto gastamos exactamente lo que predecimos.";
    }
}

/* ============================================
   ANOTACIONES / INFORMES COMPARTIDOS
   ============================================ */

/*LA SECCIÓN DE ANOTACIONES HA SIDO DESCARTADA, ASÍ QUE DE MOMENTO TODAS LAS FUNCIONES RELACIONADAS CON ELLA ESTAN COMENTADAS*/

/*const modalAnotacionesLista = document.getElementById("modalAnotacionesLista");
const modalAnotacionCrear   = document.getElementById("modalAnotacionCrear");

// Cerrar estos modales al hacer clic fuera
[modalAnotacionesLista, modalAnotacionCrear].forEach(function (modal) {
    if (!modal) return;
    modal.addEventListener("click", function (e) {
        if (e.target !== modal) return;
        const r = modal.getBoundingClientRect();
        const dentro = e.clientX >= r.left && e.clientX <= r.right &&
                       e.clientY >= r.top  && e.clientY <= r.bottom;
        if (!dentro) modal.close();
    });
});
*/

// POST helper. Devuelve el objeto `data` de la respuesta estándar del backend
//({codigo, mensaje, data}); en errores de red la promesa se rechaza.
//Esta funcion también se usa para las reclamaciones así que no la comentamos.
function anotacionesPost(params) {
    return fetch(window.location.href, {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: new URLSearchParams(params).toString()
    })
    .then(r => r.json())
    .then(resp => resp.data || {});
}

/*
function anotacionesAbrirLista() {
    if (!modalAnotacionesLista) return;
    modalAnotacionesLista.showModal();
    anotacionesCargarLista();
}

function anotacionesAbrirCrear() {
    if (!modalAnotacionCrear) return;
    // Fecha por defecto = hoy (solo si el campo está vacío).
    const hoy = new Date();
    const iso = hoy.getFullYear() + "-" +
                String(hoy.getMonth() + 1).padStart(2, "0") + "-" +
                String(hoy.getDate()).padStart(2, "0");
    const campoFecha = document.getElementById("anotacionFecha");
    if (campoFecha && !campoFecha.value) campoFecha.value = iso;
    document.getElementById("anotacionCrearErr").textContent = "";
    modalAnotacionCrear.showModal();
}

function anotacionesCargarLista() {
    const cont   = document.getElementById("anotacionesLista");
    const estado = document.getElementById("anotacionesEstado");
    cont.innerHTML = "";
    estado.textContent = "Cargando…";

    anotacionesPost({ accionAnotacion: "listar" })
        .then(data => {
            if (data.error) {
                estado.textContent = data.mensaje || "No se han podido cargar las anotaciones.";
                return;
            }
            const lista = data.anotaciones || [];
            if (lista.length === 0) {
                estado.textContent = "Todavía no hay anotaciones. Crea la primera.";
                return;
            }
            estado.textContent = lista.length + " anotación(es).";
            lista.forEach(a => cont.appendChild(anotacionCrearFila(a)));
        })
        .catch(() => { estado.textContent = "Ha ocurrido un error al cargar las anotaciones."; });
}

function anotacionCrearFila(a) {
    const card = document.createElement("div");
    card.className = "anotacion-card" + (a.obsoleta ? " anotacion-card--obsoleta" : "");
    card.dataset.id = a.id;

    card.innerHTML = `
        <div class="anotacion-cab">
            <span class="anotacion-titulo">${escHtml(String(a.titulo))}</span>
            <div class="anotacion-acciones">
                <label class="anotacion-obsoleta">
                    <input type="checkbox" ${a.obsoleta ? "checked" : ""}> obsoleta?
                </label>
                <button type="button" class="anotacion-borrar" title="Borrar anotación">Borrar</button>
            </div>
        </div>
        <div class="anotacion-meta">${escHtml(String(a.fecha))} · ${escHtml(String(a.autor))}</div>
        <div class="anotacion-contenido">${escHtml(String(a.contenido))}</div>
    `;

    const checkbox = card.querySelector('input[type="checkbox"]');
    checkbox.addEventListener("change", function () {
        anotacionToggleObsoleta(a.id, checkbox.checked, card, checkbox);
    });

    card.querySelector(".anotacion-borrar").addEventListener("click", function () {
        anotacionBorrar(a.id, card);
    });

    return card;
}

function anotacionToggleObsoleta(id, checked, card, checkbox) {
    anotacionesPost({ accionAnotacion: "toggleObsoleta", id: id, obsoleta: checked ? 1 : 0 })
        .then(data => {
            if (data.error) {
                checkbox.checked = !checked;   // revertir si el backend falló
                alert(data.mensaje || "No se pudo actualizar.");
                return;
            }
            card.classList.toggle("anotacion-card--obsoleta", checked);
        })
        .catch(() => {
            checkbox.checked = !checked;
            alert("Error de red al actualizar la anotación.");
        });
}
*/

// Confirmación con modal propio
function confirmarModal(mensaje, textoConfirmar) {
    return new Promise(function (resolve) {
        const modal = document.getElementById("modalConfirmar");
        if (!modal) { resolve(window.confirm(mensaje)); return; }  // fallback por si no existe

        document.getElementById("modalConfirmarTexto").textContent = mensaje;
        const btnOk     = document.getElementById("modalConfirmarOk");
        const btnCancel = document.getElementById("modalConfirmarCancel");
        btnOk.textContent = textoConfirmar || "Aceptar";

        function cerrar(resultado) {
            btnOk.removeEventListener("click", onOk);
            btnCancel.removeEventListener("click", onCancel);
            modal.removeEventListener("cancel", onCancelEvt);
            modal.removeEventListener("click", onBackdrop);
            modal.close();
            resolve(resultado);
        }
        function onOk()         { cerrar(true); }
        function onCancel()     { cerrar(false); }
        function onCancelEvt(e) { e.preventDefault(); cerrar(false); }  // tecla Esc
        function onBackdrop(e) {                                        // clic fuera = cancelar
            if (e.target !== modal) return;
            const r = modal.getBoundingClientRect();
            const dentro = e.clientX >= r.left && e.clientX <= r.right &&
                           e.clientY >= r.top  && e.clientY <= r.bottom;
            if (!dentro) cerrar(false);
        }

        btnOk.addEventListener("click", onOk);
        btnCancel.addEventListener("click", onCancel);
        modal.addEventListener("cancel", onCancelEvt);
        modal.addEventListener("click", onBackdrop);

        modal.showModal();
    });
}

/*
function anotacionBorrar(id, card) {
    confirmarModal("¿Seguro que quieres borrar esta anotación? No se puede deshacer.", "Sí, borrar")
        .then(function (ok) {
            if (!ok) return;
            anotacionesPost({ accionAnotacion: "borrar", id: id })
                .then(data => {
                    if (data.error) { alert(data.mensaje || "No se pudo borrar."); return; }
                    card.remove();
                    const cont   = document.getElementById("anotacionesLista");
                    const estado = document.getElementById("anotacionesEstado");
                    const n = cont.children.length;
                    estado.textContent = n === 0
                        ? "Todavía no hay anotaciones. Crea la primera."
                        : n + " anotación(es).";
                })
                .catch(() => alert("Error de red al borrar la anotación."));
        });
}

// Envío del formulario de creación.
const formAnotacion = document.getElementById("formAnotacion");
if (formAnotacion) {
    formAnotacion.addEventListener("submit", function (e) {
        e.preventDefault();
        const err = document.getElementById("anotacionCrearErr");
        const btn = document.getElementById("anotacionGuardarBtn");
        err.textContent = "";

        const titulo    = document.getElementById("anotacionTitulo").value.trim();
        const autor     = document.getElementById("anotacionAutor").value.trim();
        const fecha     = document.getElementById("anotacionFecha").value;
        const contenido = document.getElementById("anotacionContenido").value.trim();

        if (!titulo || !autor || !fecha || !contenido) {
            err.textContent = "Rellena título, nombre, fecha y contenido.";
            return;
        }

        btn.disabled = true;
        anotacionesPost({
            accionAnotacion: "crear",
            titulo: titulo, autor: autor, fecha: fecha, contenido: contenido
        })
        .then(data => {
            if (data.error) { err.textContent = data.mensaje || "No se pudo guardar."; return; }
            formAnotacion.reset();
            modalAnotacionCrear.close();
            anotacionesAbrirLista();   // mostrar la lista con la nueva anotación
        })
        .catch(() => { err.textContent = "Ha ocurrido un error al guardar."; })
        .finally(() => { btn.disabled = false; });
    });
}
*/

// ============================================================================
// RECLAMACIONES A LAS AGENCIAS
// ============================================================================
// Flujo: botón "Reclamar" -> lista de agencias -> formulario tipo correo ->
// modal de confirmación -> envío. El texto lo escribe siempre una persona: no se
// generan reclamaciones automáticas porque cada caso tiene matices propios.

// Config que devuelve el backend (agencias, correos por defecto, remitente).
// Se pide una sola vez y se cachea: no cambia durante la sesión.
let reclamacionConfig = null;

// Clic fuera cierra SOLO el selector de agencia. El formulario de redacción se
// deja a propósito sin este comportamiento: un clic despistado tiraría por la
// borda una reclamación a medio escribir.
(function () {
    const modal = document.getElementById("modalReclamaciones");
    if (!modal) return;
    modal.addEventListener("click", function (e) {
        if (e.target !== modal) return;
        const r = modal.getBoundingClientRect();
        const dentro = e.clientX >= r.left && e.clientX <= r.right &&
                       e.clientY >= r.top  && e.clientY <= r.bottom;
        if (!dentro) modal.close();
    });
})();

function reclamacionCargarConfig() {
    if (reclamacionConfig) return Promise.resolve(reclamacionConfig);

    return anotacionesPost({ accionReclamacion: "config" })
        .then(data => {
            if (data.error) throw new Error(data.mensaje || "No se pudo cargar la configuración.");
            reclamacionConfig = data;
            return data;
        });
}

function reclamacionAbrirAgencias() {
    const modal  = document.getElementById("modalReclamaciones");
    const cont   = document.getElementById("reclamacionAgencias");
    const err    = document.getElementById("reclamacionAgenciasErr");
    if (!modal) return;

    cont.innerHTML = "";
    err.textContent = "";
    modal.showModal();

    reclamacionCargarConfig()
        .then(cfg => {
            // Aviso, no bloqueo: se puede redactar igual y queda guardada aunque
            // el SMTP no esté configurado todavía.
            if (!cfg.configurado) {
                err.textContent = "Aviso: falta configurar la contraseña de la cuenta de facturación. "
                                + "Puedes redactar la reclamación y quedará guardada, pero el correo no saldrá.";
            }

            Object.keys(cfg.agencias || {}).forEach(clave => {
                const ag  = cfg.agencias[clave];
                const btn = document.createElement("button");
                btn.type = "button";
                btn.className = "boton reclamacion-agencia";
                btn.textContent = ag.nombre;
                btn.addEventListener("click", function () {
                    reclamacionAbrirCorreo(clave, ag);
                });
                cont.appendChild(btn);
            });
        })
        .catch(e => { err.textContent = e.message || "Error al cargar las agencias."; });
}

function reclamacionAbrirCorreo(clave, agencia) {
    const modalLista  = document.getElementById("modalReclamaciones");
    const modalCorreo = document.getElementById("modalReclamacionCorreo");
    if (!modalCorreo) return;

    document.getElementById("reclamacionAgencia").value      = clave;
    document.getElementById("reclamacionCorreoTitulo").textContent = "Reclamación a " + agencia.nombre;
    document.getElementById("reclamacionRemitente").value     = reclamacionConfig.remitente || "";

    // Si no hay copia configurada, se oculta la fila en vez de enseñarla vacía.
    const campoCopia = document.getElementById("reclamacionCampoCopia");
    if (campoCopia) {
        campoCopia.style.display = reclamacionConfig.copia ? "" : "none";
        document.getElementById("reclamacionCopia").value = reclamacionConfig.copia || "";
    }

    // Destinatario precargado, pero editable
    document.getElementById("reclamacionDestinatario").value  = agencia.email || "";

    const asunto = document.getElementById("reclamacionAsunto");
    if (!asunto.value) asunto.value = "Reclamación de facturación - " + agencia.nombre;

    reclamacionPrecargarCuerpo();

    document.getElementById("reclamacionAdjuntosNota").textContent =
        "(máximo " + reclamacionConfig.maxAdjuntos + " archivos, " + reclamacionConfig.maxMb + " MB en total)";
    document.getElementById("reclamacionCorreoErr").textContent = "";

    modalLista.close();
    modalCorreo.showModal();
}

function reclamacionPrecargarCuerpo() {
    const cuerpo = document.getElementById("reclamacionCuerpo");
    if (!cuerpo || cuerpo.value.trim() !== "") return;   // no pisar lo ya escrito

    const copia = reclamacionConfig.copia;
    if (!copia) return;

    cuerpo.value = "\n\nPor favor, al responder incluyan como destinatarios tanto "
                 + reclamacionConfig.remitente + " como " + copia + ". Gracias.";

    // Cursor arriba del todo: lo que se escribe va antes de la frase, no detrás.
    cuerpo.setSelectionRange(0, 0);
}

function reclamacionVolverAgencias() {
    document.getElementById("modalReclamacionCorreo").close();
    reclamacionAbrirAgencias();
}

// Lista de ficheros elegidos, para que se vea qué se va a enviar.
const inputAdjuntos = document.getElementById("reclamacionAdjuntos");

// La lista la llevamos aquí
let reclamacionFicheros = [];

// Nombre + tamaño + fecha basta para no colar dos veces el mismo fichero
function reclamacionClaveFichero(f) {
    return f.name + "|" + f.size + "|" + f.lastModified;
}

function reclamacionSincronizarInput() {
    if (!inputAdjuntos) return;
    const dt = new DataTransfer();
    reclamacionFicheros.forEach(f => dt.items.add(f));
    inputAdjuntos.files = dt.files;   // asignar .files no vuelve a disparar "change"
}

function reclamacionPintarAdjuntos() {
    const cont  = document.getElementById("reclamacionAdjuntosLista");
    const vacio = document.getElementById("reclamacionAdjuntosVacio");
    if (!cont || !inputAdjuntos) return;

    const ficheros = reclamacionFicheros;
    cont.innerHTML = "";

    if (ficheros.length === 0) {
        vacio.textContent = "Ningún archivo seleccionado";
        return;
    }

    const maximo  = (reclamacionConfig && reclamacionConfig.maxAdjuntos) || 5;
    const totalMb = ficheros.reduce((s, f) => s + f.size, 0) / 1024 / 1024;
    vacio.textContent = ficheros.length + " archivo(s) · " + totalMb.toFixed(2) + " MB en total"
                      + (ficheros.length >= maximo ? " · máximo alcanzado" : "");

    ficheros.forEach((f, i) => {
        const fila = document.createElement("div");
        fila.className = "reclamacion-adjunto";

        const nombre = document.createElement("span");
        nombre.textContent = f.name + " (" + (f.size / 1024 / 1024).toFixed(2) + " MB)";

        const quitar = document.createElement("button");
        quitar.type = "button";
        quitar.className = "reclamacion-adjunto-quitar";
        quitar.title = "Quitar este archivo";
        quitar.textContent = "✕";
        quitar.addEventListener("click", function () { reclamacionQuitarAdjunto(i); });

        fila.appendChild(nombre);
        fila.appendChild(quitar);
        cont.appendChild(fila);
    });
}

function reclamacionQuitarAdjunto(indice) {
    reclamacionFicheros.splice(indice, 1);
    reclamacionSincronizarInput();
    reclamacionPintarAdjuntos();
}

function reclamacionLimpiarAdjuntos() {
    reclamacionFicheros = [];
    reclamacionSincronizarInput();
    reclamacionPintarAdjuntos();
}

if (inputAdjuntos) {
    inputAdjuntos.addEventListener("change", function () {
        const err     = document.getElementById("reclamacionCorreoErr");
        const maximo  = (reclamacionConfig && reclamacionConfig.maxAdjuntos) || 5;
        const yaEstan = new Set(reclamacionFicheros.map(reclamacionClaveFichero));
        let rechazados = 0;

        Array.from(inputAdjuntos.files).forEach(f => {
            const clave = reclamacionClaveFichero(f);
            if (yaEstan.has(clave)) return;

            // Se corta al llegar al tope en vez de aceptarlos y avisar al enviar:
            // así la lista que se ve es siempre la que se va a mandar de verdad.
            if (reclamacionFicheros.length >= maximo) { rechazados++; return; }

            yaEstan.add(clave);
            reclamacionFicheros.push(f);
        });

        reclamacionSincronizarInput();
        reclamacionPintarAdjuntos();

        if (err) {
            err.textContent = rechazados > 0
                ? "Solo se pueden adjuntar " + maximo + " archivos: se han descartado " + rechazados + "."
                : "";
        }
    });
}

const formReclamacion = document.getElementById("formReclamacion");
if (formReclamacion) {
    formReclamacion.addEventListener("submit", function (e) {
        e.preventDefault();

        const err = document.getElementById("reclamacionCorreoErr");
        const btn = document.getElementById("reclamacionEnviarBtn");
        err.textContent = "";

        const destinatario = document.getElementById("reclamacionDestinatario").value.trim();
        const asunto       = document.getElementById("reclamacionAsunto").value.trim();
        const cuerpo       = document.getElementById("reclamacionCuerpo").value.trim();

        if (!destinatario || !asunto || !cuerpo) {
            err.textContent = "Rellena destinatario, asunto y mensaje.";
            return;
        }

        // Se comprueban los límites aquí además de en el servidor: así no hay que
        // esperar a que suban 15 MB para que los rechace.
        const ficheros = reclamacionFicheros;
        if (ficheros.length > reclamacionConfig.maxAdjuntos) {
            err.textContent = "Como máximo puedes adjuntar " + reclamacionConfig.maxAdjuntos + " archivos.";
            return;
        }
        const totalMb = ficheros.reduce((s, f) => s + f.size, 0) / 1024 / 1024;
        if (totalMb > reclamacionConfig.maxMb) {
            err.textContent = "Los adjuntos suman " + totalMb.toFixed(1) + " MB y el máximo son "
                            + reclamacionConfig.maxMb + " MB.";
            return;
        }

        confirmarModal(
            "¿Seguro que quieres enviar esta reclamación a " + destinatario + "? El correo sale inmediatamente.",
            "Sí, enviar"
        ).then(function (ok) {
            if (!ok) return;

            // FormData y no URLSearchParams: aquí van ficheros.
            const datos = new FormData(formReclamacion);
            datos.append("accionReclamacion", "enviar");

            btn.disabled = true;
            err.textContent = "Enviando…";

            fetch(window.location.href, { method: "POST", body: datos })
                // Si PHP revienta o rechaza el POST por tamaño, la respuesta es HTML
                // y no JSON. Se lee como texto para poder dar un aviso con sentido en
                // vez del "Unexpected token <" que soltaría r.json().
                .then(r => r.text())
                .then(texto => {
                    let resp;
                    try {
                        resp = JSON.parse(texto);
                    } catch (e) {
                        err.textContent = "El servidor no ha respondido correctamente. "
                                        + "Comprueba si la reclamación se ha enviado antes de reintentar.";
                        return;
                    }
                    const data = resp.data || {};
                    if (data.error) { err.textContent = data.mensaje || "No se pudo enviar."; return; }

                    formReclamacion.reset();
                    reclamacionLimpiarAdjuntos();  // reset() vacía el input, pero no nuestra lista
                    document.getElementById("modalReclamacionCorreo").close();
                    alert(data.mensaje || "Reclamación enviada.");
                })
                .catch(() => { err.textContent = "Error de red al enviar la reclamación."; })
                .finally(() => { btn.disabled = false; });
        });
    });
}

// ============================================================================
// HISTORIAL DE RECLAMACIONES YA HECHAS
// ============================================================================

const modalReclamacionesHechas = document.getElementById("modalReclamacionesHechas");

// Clic fuera cierra el historial: aquí no hay nada escrito que se pueda perder.
if (modalReclamacionesHechas) {
    modalReclamacionesHechas.addEventListener("click", function (e) {
        if (e.target !== modalReclamacionesHechas) return;
        const r = modalReclamacionesHechas.getBoundingClientRect();
        const dentro = e.clientX >= r.left && e.clientX <= r.right &&
                       e.clientY >= r.top  && e.clientY <= r.bottom;
        if (!dentro) modalReclamacionesHechas.close();
    });
}

function reclamacionesAbrirHistorial() {
    if (!modalReclamacionesHechas) return;
    modalReclamacionesHechas.showModal();
    reclamacionesCargarHistorial();
}

// "2026-07-21 14:30:00" -> "21/07/2026 14:30". Se parte a mano en vez de usar
// new Date(): esa cadena sin la T no la interpretan igual todos los navegadores.
function reclamacionFormatearFecha(f) {
    const m = String(f).match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
    if (!m) return String(f);
    return m[3] + "/" + m[2] + "/" + m[1] + " " + m[4] + ":" + m[5];
}

function reclamacionesCargarHistorial() {
    const cont   = document.getElementById("reclamacionesHechasLista");
    const estado = document.getElementById("reclamacionesHechasEstado");
    cont.innerHTML = "";
    estado.textContent = "Cargando…";

    anotacionesPost({ accionReclamacion: "listar" })
        .then(data => {
            if (data.error) {
                estado.textContent = data.mensaje || "No se han podido cargar las reclamaciones.";
                return;
            }
            const lista = data.reclamaciones || [];
            if (lista.length === 0) {
                estado.textContent = "Todavía no se ha hecho ninguna reclamación.";
                return;
            }
            estado.textContent = lista.length + " reclamación(es).";
            lista.forEach(r => cont.appendChild(reclamacionHechaCrearFila(r)));
        })
        .catch(() => { estado.textContent = "Ha ocurrido un error al cargar las reclamaciones."; });
}

function reclamacionHechaCrearFila(r) {
    const card = document.createElement("div");
    // Las que fallaron al enviarse se marcan: quedaron guardadas pero NO salieron,
    // así que puede hacer falta reenviarlas a mano.
    card.className = "anotacion-card reclamacion-card" + (r.enviado ? "" : " reclamacion-card--fallida");
    card.dataset.id = r.id;

    const adjuntos = (r.adjuntos || []).map(a => escHtml(String(a))).join(", ");

    card.innerHTML = `
        <div class="anotacion-cab">
            <span class="anotacion-titulo">${escHtml(String(r.agenciaNombre))}</span>
            <div class="anotacion-acciones">
                <span class="reclamacion-estado">${r.enviado ? "✅ Enviada" : "❌ No salió"}</span>
                <button type="button" class="anotacion-borrar" title="Borrar del registro">Borrar</button>
            </div>
        </div>
        <div class="anotacion-meta">
            ${escHtml(reclamacionFormatearFecha(r.fecha))} · ${escHtml(String(r.empleado))}
            · para ${escHtml(String(r.destinatario))}
        </div>
        <div class="reclamacion-asunto">${escHtml(String(r.asunto))}</div>
        <div class="anotacion-contenido reclamacion-cuerpo">${escHtml(String(r.cuerpo))}</div>
        ${adjuntos ? `<div class="reclamacion-meta-adjuntos">📎 ${adjuntos}</div>` : ""}
        ${!r.enviado && r.respuestaEnvio
            ? `<div class="reclamacion-error-envio">Motivo: ${escHtml(String(r.respuestaEnvio))}</div>`
            : ""}
    `;

    card.querySelector(".anotacion-borrar").addEventListener("click", function () {
        reclamacionBorrar(r.id, card);
    });

    return card;
}

function reclamacionBorrar(id, card) {
    confirmarModal(
        "¿Seguro que quieres borrar la reclamación? Esto solo lo borrará de nuestra base de datos, " +
        "no deshará la reclamación enviada.",
        "Sí, borrar"
    ).then(function (ok) {
        if (!ok) return;

        anotacionesPost({ accionReclamacion: "borrar", id: id })
            .then(data => {
                if (data.error) { alert(data.mensaje || "No se pudo borrar."); return; }
                card.remove();
                const cont   = document.getElementById("reclamacionesHechasLista");
                const estado = document.getElementById("reclamacionesHechasEstado");
                const n = cont.children.length;
                estado.textContent = n === 0
                    ? "Todavía no se ha hecho ninguna reclamación."
                    : n + " reclamación(es).";
            })
            .catch(() => alert("Error de red al borrar la reclamación."));
    });
}
