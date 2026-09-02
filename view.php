<?php componente_get('header');?>
<?php componente_get('menu');?>

<!--=========================================================================================================================-->
<!--SECCIÓN INICIAL-->
<!--=========================================================================================================================-->
<div class="contenedor">

    <h1>Procesador y comparador de facturas de envío - PDF</h1>

    <button class="helpBtn" onclick="window.miModal.showModal();">Documentación, ayuda y preguntas</button>

    <dialog id="miModal">
     <h2>Documentación, ayuda y preguntas</h2>
     <p>
INTRODUCCIÓN<br>
Este programa sirve para comparar precios calculados en nuestra base de datos y precios reales en facturas físicas para envíos realizados con diferentes compañías de transporte, y hacer un análisis comprensivo.<br>

El motivo de su creación es que actualmente los precios que nosotros predecimos y los que realmente son tienen grandes diferencias en la mayoría de los casos, y es conveniente realizar un análisis semi-automático del por qué y poder corregir estas diferencias de forma eficiente para tener una mejor gestión de nuestros recursos. Además, si en un futuro podemos ajustar nuestra predicción y que sea fiable, o actualmente vemos una clara inconsistencia en nuestra contra para un envío, se puede usar para reclamar a la agencia algunos envíos desfavorables.<br><br>

Enlaces relacionados:<br>
-Panel para comparar precios entre agencias: [enlace anonimizado]<br>
-Panel desde el cual se crean envíos en [...]: [enlace anonimizado]<br><br>

CÓMO USAR<br>
Para usar este programa, seguimos este orden de pasos:<br><br>

Simplemente subimos un PDF con una factura detallada del proveedor que queremos analizar. Importante: solo podemos usar facturas detalladas por envío, si no no es posible hacer el análisis.<br><br>

Al subir la factura, el sistema detecta automáticamente todos los números de seguimiento presentes en ella, busca cada envío en nuestra base de datos y rellena de golpe la tabla de comparaciones inferior con el análisis de todos ellos.<br><br>

<!--De forma opcional, también puedes introducir un número de seguimiento concreto en la casilla correspondiente para volver a comparar un envío individual (por ejemplo si quieres revisar en detalle la información de la "API" vs "BASE DE DATOS" vs "FACTURA"). Estos números de seguimiento los puedes conseguir fácilmente del PDF subido o de la tabla creada, que se muestra en la misma aplicación (si no sabes identificar los números de envío, lee más abajo).<br><br>-->

Actualmente las empresas que se pueden analizar son:<br>
-DHL<br>
-SEUR<br>
-SEUR EN EXCEL DETALLADO CON CONDICIONES IMPORTANTES<br>
-CHRONOPOST<br>
-TDN<br>
-MRW<br><br>

INFORMACIÓN IMPORTANTE SOBRE SEUR<br>
Las facturas simples y rápidas que SEUR nos manda no tienen el volumen. Sin embargo, podemos pedir facturas detalladas que nos mandan en excel y sí que tienen el volumen.<br>
He implementado el análisis de estas facturas más detalladas para poder tener un análisis por volumen en el caso de SEUR también, además de TDN. PERO hay que seguir unos pasos antes de hacer el análisis, debido a limitaciones de la aplicación.<br>
1 El excel que nos dan hay que formatearlo: quitamos TODAS LAS COLUMNAS excepto las siguientes: número expedición, importe facturado (sin impuestos), bultos, peso, y volumen. También tienen que estar necesariamente ordenadas como las he mencionado.<br>
2 Hay que pasar el excel a PDF con una herramienta online (por ejemplo https://www.ilovepdf.com/es/excel_a_pdf).<br>
Una vez hecho eso se puede subir la factura y se hará el análisis automático.<br><br>

CÓMO IDENTIFICAR LOS NÚMEROS DE ENVÍO PARA CADA FACTURA DE CADA EMPRESA IMPLEMENTADA<br>
A parte de encontrar los números en la tabla de la aplicación, dentro de las facturas se encuentran así:<br>
DHL: es el número de la columna “Expedición”<br>
SEUR/SEUR CON EXCEL: es el número en la columna “Nº Exp.” o "Número expedición"<br>
CHRONOPOST: es el número en la columna “N° objet”.<br>
TDN: es el número en la columna “EXPEDICIÓN”.<br>
MRW: es el número después de “Albarán”.<br>
Si queremos encontrar un número específico dentro de la factura o de la aplicación, podemos aprovecharnos de la función del navegador para buscar con el atajo ctrl+F (cmd+F en MAC).<br><br>


<!--SECCIÓN DE ANOTACIONES<br>
Como este programa es bastante contextual y puede tener varios matices en el análisis de ciertas facturas, he creado una sección de "anotaciones". Esta sección no es necesaria para usar el programa, pero es útil para tener "centralizado" cualquier descubrimiento relevante o registro de errores de aplicación que alguien encuentre usándola. Su uso es puramente para informar a los demás, de cualquier cosa que estimemos relevante en contexto de comparaciones de facturación, para no repetir información y tener un buen registro.<br><br>-->

SECCIÓN DE RECLAMACIONES<br>
De forma adicional, hay una sección para reclamar directamente desde la aplicación a las empresas con las que podemos hacer un análisis. Esto es para facilitarle el proceso a alguien que detecte un error en nuestra contra de forma bastante clara, y que no le quede duda de que merece la pena echar un vistazo a ese caso específico y consultar el por qué de la inconsistencia entre nuestros datos y los de seur o la diferencia de precio.<br>
Tengamos en cuenta también que sería conveniente solo reclamar los envíos que nos desfavorecen.<br>
Estas reclamaciones se hacen por correo, y se deben escribir manualmente. He decidido conscientemente no automatizar la reclamación porque cada caso es específico y puede tener matices o errores nuestros que no se representan en una reclamación automatizada.<br>
Las reclamaciones son equivalentes a enviar un correo. También quedan registradas en nuestra base de datos, para evitar repetir reclamaciones y que quede un buen registro. Se puede borrar el registro pero esto no deshace la reclamación.<br><br>

LIMITACIONES, ERRORES Y CASOS ESPECÍFICOS<br>
El programa trata con varios errores por parte del usuario como por parte del sistema o de la aplicación.<br><br>

Aquí una serie de errores de los que se informan:<br>
-Necesitas subir una factura antes de hacer la comparación (error de usuario).<br>
-Para comparar un envío es necesario que el envío que deseas comparar esté en la factura subida (error de usuario, si está bien implementado).<br>
-No se encuentra el envío introducido en nuestra base de datos (error del sistema).<br><br>

Para la creación de envíos en la web de [...], se introduce el peso y las dimensiones de volumen, pero no todas las empresas dan una factura detallada con el volumen. El "peso" que sale en las facturas es realmente el peso facturable, es decir, el máximo entre el peso volumétrico y el real.<br><br>

COLUMNA "PORCENTAJE COMBUSTIBLE USADO"<br>
Es el recargo de combustible con el que NOSOTROS calculamos el precio de ese envío, no el que necesariamente aplicó la agencia en su factura. Puede explicar parte de la diferencia los precios: cada transportista publica su porcentaje y lo cambia cada mes o cada semana, y nosotros lo recogemos automáticamente (a SEUR, DHL y CHRONOPOST hay que cargárselo a mano porque sus webs bloquean la recogida automática). Entre paréntesis se indica de dónde salió ese porcentaje:<br>
-"exacto": teníamos el porcentaje del transportista para la fecha del envío. Es el caso bueno.<br>
-"arrastrado": el último porcentaje que teníamos ya había caducado y se reutilizó. Puede no coincidir con el que aplicó la agencia, sobre todo si a alguna de las que se cargan a mano se le pasó un mes.<br>
-"por defecto": no teníamos ningún dato de ese transportista y se usó el 15,5% por defecto.<br>
-"constante": el envío es anterior a que el sistema usara el porcentaje real de cada transportista, o se creó por una vía que no guarda el detalle de la tarifa. Se calculó con el 15,5% fijo de configuración.<br>
Los tres últimos casos significan que el porcentaje probablemente no era el que tocaba, así que una desviación de precio en esos envíos puede venir de ahí y no de un error de la agencia. Ténlo en cuenta antes de reclamar.<br><br>

Hay algunas empresas que actualmente no están implementadas para analizar por limitaciones externas:<br>
-CTT, debido a que no detalla sus facturas por envío.<br>
-VIAXPRESS, por la misma razón que CTT.<br>
-GEODIS, porque nuestros números de envío en la base de datos no coinciden con el de las facturas.<br>
-Cualquier otra empresa que no se haya mencionado, porque el programador no disponía de facturas de ella.<br><br>
 
Además, hay un error detectado para DHL, que sí se puede analizar en la mayoría de los casos: a veces no encuentra varios números de seguimiento dentro de la factura cuando sí que está debido a logísticas del formato del PDF.<br><br>

La base de datos a veces identifica y recoge un envío de forma correcta, pero el envío tiene datos vacíos o a 0. Estos envíos son casos específicos que no hemos calculado bien (varios bultos, un bulto con varios productos, letras corpóreas, productos específicos...). Estan separados en las tablas y no se tienen en cuenta para el balance global. Si algún número de envío no lo encuentra en la base de datos, no aparecerá en la tabla <br><br>

Hay que tener en cuenta que si se intentan procesar facturas muy antiguas, o anteriores a la implementación de ciertas mejoras, los precios calculados y/o datos disponibles probablemente usen criterios antiguos y hayan más errores en el sistema. Por ejemplo, ya se ha arreglado el que salga el precio a 0 cuando hay varios bultos, pero los envíos antiguos no representan este cambio.<br><br>

También hay unos pocos casos en los que la empresa de transporte divide la facturación de un envío entre 2 facturas, aplicando cargos "extra" en una segunda factura. Este caso no se tiene en cuenta en la aplicación, pero no es común. Probablemente aquí se vean como casos en los que los envíos nos salen bastante favorables, ya que no tienen en cuenta en la factura parte del precio que nos cobran en otra.<br><br>

Finalmente, para este programa asumimos que cada empresa tiene una estructura en sus facturas, y extraemos los datos en base a ello. Sin embargo, si una empresa por algún motivo cambiara su estructura de factura, probablemente no funcionaría el programa. Hace falta avisar de ello.<br><br>
</p>
     <button class="btnCerrar" onclick="window.miModal.close();">Cerrar ventana</button>
  </dialog>

 <div class="subida">


    <form id=formPdf method="POST" enctype="multipart/form-data">

        <label for="pdf" class="boton">
            Seleccionar factura
        </label>

        <input type="file" name="pdf" id="pdf" accept=".pdf">

    </form>

  <p id="nombreArchivo">
    <?= $filename ?? 'Ningún archivo seleccionado' ?>
  </p>

<!--=========================================================================================================================-->
<!--ESTA PARTE MUESTRA LA FACTURA REAL SUBIDA EN PDF, EN CASO DE QUERER REVISARLO O COPIAR Y PEGAR NÚMEROS DE ENVÍO-->
<!--=========================================================================================================================-->
<div class="parte_pdf">
      <h2 class="sr-only">Factura real en PDF</h2>
        <?php if ($pdfUrl): ?>
        <iframe 
            src="<?= htmlspecialchars($pdfUrl) ?>" 
            type="application/pdf"
            width="100%" 
            height="600px"
            style="border: 1px solid #ccc; border-radius: 4px;">
            <p>Tu navegador no puede mostrar el PDF. 
               <a href="<?= htmlspecialchars($pdfUrl) ?>">Descárgalo aquí</a>.
            </p>
        </iframe>
    <?php else: ?>
        <div>No se ha subido una factura todavía.</div>
    <?php endif; ?>
</div>



<!--PARTE DE COMPARACION MANUAL DESCARTADA-->
<!--=========================================================================================================================-->
<!--ESTA PARTE ES PARA BUSCAR EL ENVÍO QUE SE QUIERE COMPARAR EN LA FACTURA INTRODUCIENDO DATOS-->
<!--AQUÍ NO SE HARÁ EL CÁLCULO, SOLO SE INTRODUCIRÁ EL NUMERO DE SEGUIMIENTO DEL ENVÍO-->
<!--PARA BUSCAR EL PRECÁLCULO EN LA BASE DE DATOS, DONDE YA ESTÁ HECHO-->
<!--Y LUEGO BUSCAR DENTRO DE LA FACTURA PARA VER EL PRECIO REAL Y COMPARARLO POSTERIORMENTE-->  
<!--=========================================================================================================================-->
<!--
<div class="wrap">
    <h2 class="sr-only">Envío a comparar</h2>
    <div class="nota">
        Al subir una factura se comparan automáticamente todos los envíos que se encuentran en ella.
        Opcionalmente, puedes introducir aquí un número de seguimiento para comparar un envío concreto de nuevo.
    </div>

    <div class="form-row" id="campoSeguimiento">
        <div class="field">
            <input id="numSeg" placeholder="Número de envío" />
        </div>
    </div>

    <button type="button" class="btn-add" onclick="buscarEnBaseDatos()">
        <i class="ti ti-plus" aria-hidden=999932272948"true"></i> Comparar envío
    </button>

    <div class="nota">
        Datos del envío (en nuestra base de datos, no tiene por qué ser lo que le enviamos a la agencia. Mirar tabla o resultado de comparación "manual" para eso)
    </div>

    <div class="form-row">

        <div class="field">
            <label for="peso">Peso real (kg)</label>
            <input id="peso" type="number" min="0" step="0.01" placeholder="0.00" disabled />
        </div>

        <div class="field">
            <label for="ancho">Ancho (cm)</label>
            <input id="ancho" type="number" min="0" placeholder="0.00" disabled />
        </div>

        <div class="field">
            <label for="alto">Alto (cm)</label>
            <input id="alto" type="number" min="0" placeholder="0.00" disabled />
        </div>

        <div class="field">
            <label for="hondo">Hondo (cm)</label>
            <input id="hondo" type="number" min="0" placeholder="0.00" disabled/>
        </div>

        <div class="field">
            <label for="agencia">Agencia</label>
            <select id="selector" name="agencias" id="agencias" disabled>
              <option value="defaultAgencia">Agencia</option>
              <option value="mrw">MRW</option>
              <option value="tdn">TDN</option>
              <option value="geodis">GEODIS</option>
              <option value="seur">SEUR</option>
              <option value="chronopost">CHRONOPOST</option>
              <option value="viaxpress">VIAXPRESS</option>
              <option value="dhl">DHL</option>
              <option value="ctt">CTT</option>
            </select>
        </div>

        <div class="field">
            <label for="numSegCargado">Envío cargado</label>
            <input id="numSegCargado" disabled/>
        </div>

        <div class="field">
            <label for="precioPrecalc">Precio precalculado</label>
            <input id="precioPrecalc" min="0" placeholder="0.00" disabled/>
        </div>
    </div>
    <div class="err" id="err-msg"></div>
</div>
    -->

<!--PARTE DE ANOTACIONES DESCARTADA-->
<!--=========================================================================================================================-->
<!--ESTA PARTE ES PARA CREAR ANOTACIONES E INFORMES SOBRE COSAS DESCUBIERTAS-->
<!--=========================================================================================================================-->
<!--<div class="wrap">
<h3>Anotaciones</h3>
<p class="nota">Esta sección es para crear informes, observaciones o anotaciones de lo que uno puede descubir usando la aplicación. Estas anotaciones serán visibles para todos los demás que usen la aplicación. Queda registro de fecha, quién la ha hecho y si sigue siendo relevante.</p>
<div class="anotaciones-botones">
    <button type="button" class="boton" id="btnveranot" onclick="anotacionesAbrirLista()">Ver anotaciones</button>
</div>
</div>-->

<!-- MODAL: LISTA DE ANOTACIONES -->
<!--<dialog id="modalAnotacionesLista">
    <h2>Anotaciones</h2>
    <p class="nota">Marca "obsoleta" cuando una anotación deje de ser relevante. Cualquiera puede borrarlas.</p>
    <div id="anotacionesEstado" class="nota"></div>
    <div id="anotacionesLista"></div>
    <button type="button" class="boton" id="btncrearanot"onclick="anotacionesAbrirCrear()">Crear nueva anotación</button>
    <button type="button" class="btnCerrar" onclick="window.modalAnotacionesLista.close();">Cerrar ventana</button>
</dialog> -->

<!-- MODAL: CREAR NUEVA ANOTACIÓN -->
<!--<dialog id="modalAnotacionCrear">
    <h2>Crear nueva anotación</h2>
    <form id="formAnotacion" class="anotacion-form">
        <label class="anotacion-campo">
            <span>Título</span>
            <input type="text" name="titulo" id="anotacionTitulo" maxlength="255" required />
        </label>
        <label class="anotacion-campo">
            <span>Nombre (autor)</span>
            <input type="text" name="autor" id="anotacionAutor" maxlength="255" required />
        </label>
        <label class="anotacion-campo">
            <span>Fecha</span>
            <input type="date" name="fecha" id="anotacionFecha" required />
        </label>
        <label class="anotacion-campo">
            <span>Contenido</span>
            <textarea name="contenido" id="anotacionContenido" rows="8" required
                      placeholder="Escribe aquí."></textarea>
        </label>
        <div class="err" id="anotacionCrearErr"></div>
        <div class="anotacion-form-acciones">
            <button type="button" class="btnCerrar" onclick="window.modalAnotacionCrear.close();">Cancelar</button>
            <button type="submit" class="boton" id="anotacionGuardarBtn">Guardar anotación</button>
        </div>
    </form>
</dialog> -->

<!-- MODAL: CONFIRMACIÓN GENÉRICA (borrar, etc.). Se abre por encima de los demás. -->
<dialog id="modalConfirmar">
    <p id="modalConfirmarTexto" class="modal-confirmar-texto"></p>
    <div class="modal-confirmar-acciones">
        <button type="button" class="btnCerrar" id="modalConfirmarCancel">Cancelar</button>
        <button type="button" class="boton modal-confirmar-peligro" id="modalConfirmarOk">Borrar</button>
    </div>
</dialog>

<!--=========================================================================================================================-->
<!-- ESTA PARTE MUESTRA LA COMPARACIÓN ENTRE LA FACTURA PRECALCULADA Y LA FACTURA REAL -->
<!--=========================================================================================================================-->
</div>
    <div class="resultado">
           <div id="textoResultado">
             <?php if (!$pdfUrl): ?>
               Sube una factura en PDF para empezar.
             <?php elseif (!empty($comparacionesAuto)): ?>
               Se han comparado automáticamente <?= count($comparacionesAuto) ?> envío(s) encontrados en la factura, con un margen de error del 6% respecto al precio real.
             <?php else: ?>
               No se ha podido comparar ningún envío automáticamente. Puedes intentar introducir un número de seguimiento manualmente.
             <?php endif; ?>
    </div>

    <div class="seccion_reclamar">
        <p class="nota">Vees alguna inconsistencia en nuestra contra? Reclama:</p>
        <button type="button" class="boton" id="btnReclamar" onclick="reclamacionAbrirAgencias()">Reclamar</button>
        <button type="button" class="boton" id="btnVerReclamaciones" onclick="reclamacionesAbrirHistorial()">Ver reclamaciones hechas</button>

        <!-- MODAL 3: HISTORIAL DE RECLAMACIONES -->
        <dialog id="modalReclamacionesHechas">
            <h2>Reclamaciones hechas</h2>
            <p class="nota">Registro de lo ya reclamado, para no reclamar dos veces el mismo envío. Borrar una entrada solo la quita de aquí: no deshace el correo enviado.</p>
            <div id="reclamacionesHechasEstado" class="nota"></div>
            <div id="reclamacionesHechasLista"></div>
            <button type="button" class="btnCerrar" onclick="window.modalReclamacionesHechas.close();">Cerrar ventana</button>
        </dialog>

        <!-- MODAL 1: ELEGIR AGENCIA -->
        <dialog id="modalReclamaciones">
            <h2>Reclamar a una agencia</h2>
            <p class="nota">Asegúrate de que la reclamación tiene sentido antes de reclamar. El programa puede tener errores en algunos casos. Reclama solo envíos que vayan en nuestra contra.</p>
            <p>A qué agencia quieres reclamar?</p>
            <div id="reclamacionAgencias" class="reclamacion-agencias"></div>
            <div class="err" id="reclamacionAgenciasErr"></div>
            <button class="btnCerrar" onclick="window.modalReclamaciones.close();">Cerrar ventana</button>
        </dialog>

        <!-- MODAL 2: REDACTAR EL CORREO -->
        <dialog id="modalReclamacionCorreo">
            <h2 id="reclamacionCorreoTitulo">Reclamación</h2>
            <p class="nota">Escribe la reclamación como un correo normal. Sale desde la cuenta de facturación de la empresa, y por defecto se pide que se responda a taller@empresa.com y este mismo correo.</p>
            <form id="formReclamacion" class="anotacion-form">
                <input type="hidden" name="agencia" id="reclamacionAgencia" />

                <label class="anotacion-campo">
                    <span>De</span>
                    <input type="text" id="reclamacionRemitente" disabled />
                </label>

                <!-- Esta dirección la fija el servidor (config_reclamaciones.php). NO recibe
                     copia del envío: solo queda incluida cuando la agencia responde. -->
                <label class="anotacion-campo" id="reclamacionCampoCopia">
                    <span>Las respuestas llegarán también a</span>
                    <input type="text" id="reclamacionCopia" disabled />
                </label>

                <label class="anotacion-campo">
                    <span>Para</span>
                    <input type="email" name="destinatario" id="reclamacionDestinatario" maxlength="255" required />
                </label>

                <label class="anotacion-campo">
                    <span>Asunto</span>
                    <input type="text" name="asunto" id="reclamacionAsunto" maxlength="255" required />
                </label>

                <label class="anotacion-campo">
                    <span>Mensaje</span>
                    <textarea name="cuerpo" id="reclamacionCuerpo" rows="12" required
                              placeholder="Explica el envío y el motivo de la reclamación: número de seguimiento, qué dice la factura, qué dicen nuestros datos y qué pedimos."></textarea>
                </label>
                <div class="anotacion-campo">
                    <span>Adjuntos <span class="nota" id="reclamacionAdjuntosNota"></span></span>
                    <div class="reclamacion-adjuntar-fila">
                        <label for="reclamacionAdjuntos" class="boton reclamacion-adjuntar">
                            <i class="ti ti-paperclip" aria-hidden="true"></i> Adjuntar archivos
                        </label>
                        <span class="nota" id="reclamacionAdjuntosVacio">Ningún archivo seleccionado</span>
                    </div>
                    <input type="file" name="adjuntos[]" id="reclamacionAdjuntos" multiple />
                </div>
                <div id="reclamacionAdjuntosLista" class="reclamacion-adjuntos"></div>

                <div class="err" id="reclamacionCorreoErr"></div>

                <div class="anotacion-form-acciones">
                    <button type="button" class="btnCerrar" onclick="window.modalReclamacionCorreo.close();">Cancelar</button>
                    <button type="button" class="boton" id="reclamacionVolverBtn" onclick="reclamacionVolverAgencias()">Cambiar agencia</button>
                    <button type="submit" class="boton" id="reclamacionEnviarBtn">Enviar reclamación</button>
                </div>
            </form>
        </dialog>
    </div>

    <table id="tablaComparaciones" border="1" cellspacing="0" cellpadding="5">
    <caption>
      <div class="separacionHeaderTabla">
      <p id = "tituloTabla">TABLA DE COMPARACIONES</p>
      </div>
      
      <div class="separacionHeaderTabla">
        <div id="resumenDiferencias" class="resumen-dif <?= $pdfUrl ? '' : 'oculto' ?>">
          <div class="dif-card dif-card--favor">
            <span class="dif-card__label">A nuestro favor</span>
            <span class="dif-card__valor" id="diferenciaFavor">—</span>
          </div>
          <div class="dif-card dif-card--contra">
            <span class="dif-card__label">A nuestra contra</span>
            <span class="dif-card__valor" id="diferenciaContra">—</span>
          </div>
          <div class="dif-card dif-card--total">
            <span class="dif-card__label">Balance total</span>
            <span class="dif-card__valor" id="diferenciaTotalValor">—</span>
          </div>
        </div>
        <p id="diferenciaTotalInfo" class="dif-explicacion <?= $pdfUrl ? '' : 'oculto' ?>"></p>
      </div>

      <div class="separacionHeaderTabla">
      <p id="elementosTotales" class="<?= $pdfUrl ? '' : 'oculto' ?>"></p>
      <p id="informacionExtra" class="nota" class="<?= $pdfUrl ? '' : 'oculto' ?>"></p>
      </div>

      <div class="separacionHeaderTabla">
      <p>Filtros</p>
      <p class="nota">Los filtros por volumen solo funcionan cuando el volumen está disponible. En los filtros por peso, se comprueba que el peso de la factura coincida o con el real o con el volumétrico.</p>
      <div id="lineaFiltrosBtn">
        <button class="botonFiltro" onclick="cargarTodosLosEnvios()">Todos</button>
        <button class="botonFiltro" onclick="cargarTodosLosEnvios2()">Todos (incluso precio a 0)</button>
        <button class="botonFiltro" onclick="cargarEnviosCorrectos()">Mismo precio (±6%)</button>
        <button class="botonFiltro" onclick="cargarPrecioYPesoDistintos()">Precio distinto, peso distinto</button>
        <button class="botonFiltro" onclick="cargarPrecioDistintoPesoIgual()">Precio distinto, peso igual</button>
        <button class="botonFiltro" onclick="cargarPrecioYVolumenDistintos()">Precio distinto, volumen distinto</button>
        <button class="botonFiltro" onclick="cargarPrecioDistintoVolumenIgual()">Precio distinto, volumen igual</button>
        <button class="botonFiltro" onclick="cargarPesoYVolumenIgual()">Peso y volumen igual</button>
        <button class="botonFiltro" onclick="cargarSoloMultibulto()"> Multibulto (incluso precio a 0)</button>
        <button class="botonFiltro" onclick="cargarTodoCorrecto()">TODO correcto</button>
      </div>
      </div>
    </caption>

    <thead>
        <tr>
            <th rowspan="2">Número de seguimiento de envío</th>
            <th rowspan="2">Agencia</th>
            <th rowspan="2">Servicio agencia (si procede)</th>
            <th rowspan="2">Precio en BD (incluye IVA)</th>
            <th rowspan="2">Precio en factura (+ IVA 21%)</th>
            <th rowspan="2">Diferencia (BD − factura)</th>
            <th rowspan="2">¿Coincide precio? (margen 6%)</th>
            <th colspan="5" class="grupo-cabecera">NUESTROS DATOS</th>
            <th colspan="3" class="grupo-cabecera">DATOS EN FACTURA</th>
            <th rowspan="2">Ver productos</th>
        </tr>
        <tr>
            <th>Bultos enviados API</th>
            <th>Volumen enviado API</th>
            <th>Peso real enviado API</th>
            <th>Se cobra por peso vol. o real? (Según nosotros)</th>
            <th>Porcentaje combustible usado</th>
            <th>Bultos en factura</th>
            <th>Volumen en factura</th>
            <th>Peso en factura (máximo entre vol. y real para ellos)</th>
        </tr>
    </thead>

    <tbody>
    </tbody>
</table>

</div>

</div>
<script>
    // Comparaciones generadas automáticamente por el backend al subir la factura.
    // comparar_facturas.js las recorre al cargar para rellenar la tabla.
    window.comparacionesAuto = <?= json_encode($comparacionesAuto ?? [], JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php componente_get('footer');?>
<?php componente_get('css_js');?>