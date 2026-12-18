"use scrict"
document.addEventListener('DOMContentLoaded', e => {

    let inputs = document.querySelectorAll(".inputFiltrosNoticias");
    let botones = document.querySelectorAll(".botonFiltro");
    document.getElementById("Categoria").addEventListener("change", function() {
        filtrarNoticia("Categoria");
    });
    // limpiar contenedor si vacían input
    inputs.forEach(input => {
        input.addEventListener("blur", function() {
            if (this.value === "") {
                limpiarContenedor();
            }
        });
    });

    // búsqueda SOLO con botón
    botones.forEach(boton => {
        boton.addEventListener("click", function(e) {
            e.preventDefault();

            let input = boton.previousElementSibling;
            filtrarNoticia(input.id);
        });
    });

});




function limpiarContenedor(id) {
    if (document.getElementById(`${id}`).value == "") {
        let container = document.getElementById("noticias-container");
        container.innerHTML = "";
    }
}

function filtrarNoticia(id) {

    let input = document.getElementById(id);

    if (input.value !== "") {
        let search = input.value;

        if (id !== "Fecha" && id !== "Categoria" && search.length < 2) return;

        let rutas = {
            Titulo: "/noticias/buscadorTitulo",
            Categoria: "/noticias/buscadorCategoria",
            Fecha: "/noticias/buscadorFecha"
        };

        if (!rutas[id]) return;
        let container = document.getElementById("noticias-container");
        container.innerHTML = "";
        let url = rutas[id] + "?busqueda=" + encodeURIComponent(search);
        fetch(url, {
                method: 'GET',
                headers: { 'Accept': 'application/json' }
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error("Error en servidor");
                }
                return response.text();
            })
            .then(text => {


                // si viene vacío → tratarlo como array vacío
                if (!text || text.trim() === "") {
                    showContent([]);
                    return;
                }

                let data = JSON.parse(text);

                showContent(data);
            })
            .catch(error => console.log("ERROR:", error));

    }
}

// Escapa texto antes de meterlo en innerHTML: un título con <script> o <img onerror>
// se muestra como texto en vez de ejecutarse (XSS).
function escaparHtml(valor) {
    return String(valor ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#39;");
}

// Solo URLs http(s) para la imagen (nada de javascript: ni data:)
function urlSegura(valor, porDefecto) {
    try {
        let url = new URL(valor, window.location.origin);
        return ["http:", "https:"].includes(url.protocol) ? url.href : porDefecto;
    } catch (e) {
        return porDefecto;
    }
}

function showContent(results) {
    let container = document.getElementById("noticias-container");
    container.innerHTML = "";
    if (results.length === 0) {
        container.innerHTML += `<p> No se encontraron resultados</p>`;
    }
    results.forEach(noticia => {
        let fechaCreado = new Date(noticia.created_at);
        let soloFechaCreado = fechaCreado.toISOString().split('T')[0];
        let fechaActualizado = new Date(noticia.updated_at);
        let soloFechaActualizado = fechaActualizado.toISOString().split('T')[0];
        let card = document.createElement('div');
        card.classList.add("row")
        card.classList.add("container-card")
        let contenido = `
                <div class="card mb-3">
                    <img src="${escaparHtml(urlSegura(noticia.imagen, '/img/default.png'))}" class="card-img-top1"
                        alt="${escaparHtml(noticia.titulo)}">
                    <div class="card-body">
                        <h5 class="card-title">${escaparHtml(noticia.titulo)}</h5>
                        <p class="card-text">Categoría : ${escaparHtml(noticia.categoria)}</p>
                        <div class="container-vermas">
                            <p class="card-text actualizacionFecha"><small class="text-body-secondary">Publicación : ${soloFechaCreado}</small></p>
                            <p class="card-text actualizacionFecha"><small class="text-body-secondary">Última actualización: ${soloFechaActualizado}</small></p>
                            <button class="vermas"><a href="noticias/${encodeURIComponent(noticia.id)}">Ver más</a></button>
                        </div>
                    </div>
                </div>`;
        card.innerHTML = contenido;
        container.appendChild(card);

    });
    let linea = document.createElement('hr');

    container.appendChild(linea);
}