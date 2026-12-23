/**
 * Pestaña "Precios actuales": programar cambio de precio.
 *
 * El formulario no guarda directamente: abre un resumen por estación (actual → nuevo),
 * envía por POST a supply.send_prices y muestra el resultado de cada estación.
 */
(function ($) {
	"use strict";

	const form = document.getElementById("fp-schedule-form");
	if (!form) return;

	const FAMILY = { 179: "regular", 192: "regular", 180: "premium", 193: "premium", 181: "diesel" };
	const RESULT = {
		ok: { text: "Programado", css: "fp-down" },
		sin_conexion: { text: "Sin conexión. No se guardó.", css: "fp-up" },
		error: { text: "No se guardó.", css: "fp-up" },
		parcial: { text: "Guardado en la central, pero no en la estación. No lo repitas; avisa a Sistemas.", css: "fp-up" },
	};

	const money = new Intl.NumberFormat("es-MX", { style: "currency", currency: "MXN" });
	const signed = new Intl.NumberFormat("es-MX", { minimumFractionDigits: 2, maximumFractionDigits: 2, signDisplay: "exceptZero" });
	const dayFmt = new Intl.DateTimeFormat("es-MX", { weekday: "long", day: "numeric", month: "long", year: "numeric" });

	const $table = $("#datatable_product_prices");
	const $modal = $("#fp-confirm-modal");
	const $send = $("#fp-confirm-send");
	const $back = $("#fp-confirm-back");
	const $close = $modal.find(".btn-close");
	const $message = $("#fp-confirm-message");
	const $stations = $("#codgas");
	const modal = bootstrap.Modal.getOrCreateInstance($modal[0]);

	let pending = null; // datos que el usuario está confirmando
	let sending = false;
	let reloadOnClose = false;

	const plural = (n) => `${n} ${n === 1 ? "estación" : "estaciones"}`;

	// ── estaciones sin conexión en la lista ──────────────────────
	function showOffline(json) {
		const names = (json && json.offline) || [];
		$("#fp-table-offline")
			.toggleClass("d-none", !names.length)
			.find(".fp-offline")
			.text(names.length ? `${plural(names.length)} sin conexión no ${names.length === 1 ? "aparece" : "aparecen"} en esta lista: ${names.join(", ")}.` : "");
	}
	$table.on("xhr.dt", (e, settings, json) => showOffline(json));

	// Exporta solo esta tabla: .buttons-excel también existe en la pestaña Histórico.
	$("#fp-export-current").on("click", function (e) {
		e.preventDefault();
		$table.DataTable().button(0).trigger();
	});

	// ── resumen ──────────────────────────────────────────────────
	function currentPrice(codgas, product) {
		const row = $table
			.DataTable()
			.rows()
			.data()
			.toArray()
			.find((r) => Number(r.codgas) === codgas);
		const current = row && row[FAMILY[product]].actual;
		return current ? current.pre : null;
	}

	function diffCell(current, next) {
		const $td = $('<td class="text-end fp-num">');
		if (current === null) return $td.text("—");
		const diff = Math.round((next - current) * 100) / 100;
		if (!diff) return $td.append($('<span class="fp-flat">').text("sin cambio"));
		return $td.append(
			$(`<span class="${diff > 0 ? "fp-up" : "fp-down"}">`).append($(`<i class="fa-solid fa-arrow-${diff > 0 ? "up" : "down"} me-1" aria-hidden="true"></i>`), signed.format(diff))
		);
	}

	function setMessage(type, text) {
		$message.attr("class", `alert p-2 ${type ? `alert-${type}` : "d-none"}`).text(text || "");
	}

	function setSending(on) {
		sending = on;
		$send.add($back).add($close).prop("disabled", on);
		if (on) $send.html('<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Programando…');
	}

	form.addEventListener("submit", function (e) {
		e.preventDefault();
		const codgas = ($stations.val() || []).map(Number);
		if (!codgas.length) {
			toastr.warning("Selecciona al menos una estación.");
			return;
		}
		pending = { product: $("#product").val(), from: $("#from").val(), hour: $("#hour").val(), pre: $("#pre").val(), codgas };
		if (!pending.from || !pending.hour) {
			toastr.warning("Indica la fecha y la hora del cambio.");
			return;
		}

		const next = Number(pending.pre);
		const [y, m, d] = pending.from.split("-").map(Number);
		$("#fp-confirm-summary").empty().append(
			$("<strong>").text(`${$("#product option:selected").text().trim()} a ${money.format(next)} por litro`),
			$("<br>"),
			document.createTextNode(`Se aplicará el ${dayFmt.format(new Date(y, m - 1, d))} a las ${pending.hour} h.`)
		);

		$("#fp-confirm-table tbody").html(
			codgas.map((code) => {
				const current = currentPrice(code, pending.product);
				const name = $stations.find("option").filter((_, o) => Number(o.value) === code).text().trim();
				return $("<tr>").attr("data-codgas", code).append(
					$("<td>").append($("<div>").text(name), $('<div class="fp-confirm-result">')),
					$('<td class="text-end fp-num">').text(current === null ? "Sin dato" : money.format(current)),
					$('<td class="text-end fp-num fw-bold">').text(money.format(next)),
					diffCell(current, next)
				);
			})
		);
		setMessage(null);
		$("#fp-confirm-title").text("Confirmar cambio de precio");
		$back.text("Volver a editar").removeClass("d-none");
		$send.removeClass("d-none").prop("disabled", false).text(`Programar en ${plural(codgas.length)}`);
		reloadOnClose = false;
		modal.show();
	});

	// ── envío ────────────────────────────────────────────────────
	function finish(title, type, text) {
		setSending(false);
		$("#fp-confirm-title").text(title);
		setMessage(type, text);
		$send.addClass("d-none");
		$back.text("Cerrar");
		$message.trigger("focus");
	}

	function showResults(results) {
		const byStation = new Map(results.map((r) => [Number(r.codgas), r.status]));
		pending.codgas.forEach((code) => {
			const info = RESULT[byStation.get(code)] || RESULT.error;
			$(`#fp-confirm-table tr[data-codgas="${code}"] .fp-confirm-result`).addClass(info.css).text(info.text);
		});

		const ok = results.filter((r) => r.status === "ok").length;
		if (ok === pending.codgas.length) {
			reloadOnClose = true;
			finish("Precio programado", "success", `El precio quedó programado en ${plural(ok)}.`);
			return;
		}
		// Se dejan seleccionadas solo las que no guardaron nada, listas para reintentar.
		const retry = pending.codgas.filter((c) => !["ok", "parcial"].includes(byStation.get(c)));
		$stations.selectpicker("val", retry.map(String)).trigger("change");
		reload_product_prices();
		finish(
			ok ? "Precio programado parcialmente" : "No se completó la programación",
			ok ? "warning" : "danger",
			`Programado en ${ok} de ${plural(pending.codgas.length)}.${retry.length ? " Las que no se guardaron siguen seleccionadas para que puedas reintentar." : ""}`
		);
	}

	$send.on("click", function () {
		if (sending || !pending) return;
		setSending(true);
		setMessage(null);
		$.ajax({ url: form.action, type: "POST", dataType: "json", data: pending })
			.done(function (res) {
				if (res && Array.isArray(res.results)) showResults(res.results);
				else unknownResult();
			})
			.fail(function (xhr) {
				// Solo 403/422 garantizan que el servidor rechazó todo antes de guardar.
				const error = [403, 422].includes(xhr.status) && xhr.responseJSON && xhr.responseJSON.error;
				if (error) finish("No se programó el precio", "danger", `${error} No se guardó ningún cambio.`);
				else unknownResult();
			});
	});

	// Sin respuesta legible no se sabe qué alcanzó a guardarse: no se ofrece reintentar.
	function unknownResult() {
		reload_product_prices();
		finish("No se pudo confirmar el resultado", "danger", "Se perdió la respuesta del servidor y algunas estaciones pudieron guardarse. Revisa la programación y la bitácora antes de volver a intentarlo.");
	}

	$modal
		.on("hide.bs.modal", (e) => {
			if (sending) e.preventDefault();
		})
		.on("hidden.bs.modal", () => {
			if (reloadOnClose) window.location.reload();
		});
})(jQuery);
