"""Envía dos acumulados mensuales de incidencias por fecha de apertura.

Ejecutar una vez al mes desde el programador del servidor. --dry-run consulta la
base de datos y muestra los destinatarios y totales sin enviar mensajes.
Requiere EFC_CONC_DB_HOST, EFC_CONC_DB_USER y EFC_CONC_DB_PASSWORD; acepta las
variables SMTP_* y TERMINAL_EMAIL_TO_1/2 del correo semanal.
"""
from __future__ import annotations

import argparse
from datetime import date, datetime, timedelta
from email.message import EmailMessage
from html import escape
import os
from pathlib import Path
import re
import smtplib
import sys
from urllib.parse import parse_qsl, urlencode, urlsplit, urlunsplit
from zoneinfo import ZoneInfo

import pyodbc


SCRIPT_DIR = Path(__file__).resolve().parent
LOCAL_TIMEZONE = ZoneInfo("America/Ojinaga")
MONTHS = ("Ene", "Feb", "Mar", "Abr", "May", "Jun", "Jul", "Ago", "Sep", "Oct", "Nov", "Dic")
MONTH_NAMES = ("enero", "febrero", "marzo", "abril", "mayo", "junio", "julio", "agosto", "septiembre", "octubre", "noviembre", "diciembre")
CATEGORIES = (("internas", "Urovo / Verifone", "TERMINAL_EMAIL_TO_1"),
              ("valeras", "Valeras", "TERMINAL_EMAIL_TO_2"))


def load_env_file() -> None:
    for path in (SCRIPT_DIR / ".env", SCRIPT_DIR.parent / ".env", Path.cwd() / ".env"):
        if path.is_file():
            for raw_line in path.read_text(encoding="utf-8-sig").splitlines():
                line = raw_line.strip()
                if line and not line.startswith("#") and "=" in line:
                    name, value = line.split("=", 1)
                    os.environ.setdefault(name.strip(), value.strip().strip('"').strip("'"))
            break


def env_first(*names: str, default: str = "") -> str:
    return next((value for name in names if (value := os.environ.get(name, "").strip())), default)


def db_connection() -> pyodbc.Connection:
    host = env_first("EFC_CONC_DB_HOST", "DB_HOST")
    name = env_first("EFC_CONC_DB_NAME", "DB_NAME", default="TG")
    user = env_first("EFC_CONC_DB_USER", "DB_USER")
    password = env_first("EFC_CONC_DB_PASSWORD", "DB_PASSWORD")
    if not all((host, user, password)):
        raise RuntimeError("Faltan EFC_CONC_DB_HOST, EFC_CONC_DB_USER o EFC_CONC_DB_PASSWORD")
    port = env_first("EFC_CONC_DB_PORT", "DB_PORT", default="1433")
    driver = env_first("EFC_CONC_DB_DRIVER", "DB_DRIVER", default="ODBC Driver 17 for SQL Server")
    trust = env_first("EFC_CONC_DB_TRUST_CERTIFICATE", "DB_TRUST_CERTIFICATE", default="yes")
    return pyodbc.connect(
        f"DRIVER={{{driver}}};SERVER={host},{port};DATABASE={name};"
        f"UID={user};PWD={password};TrustServerCertificate={trust};", autocommit=True)


def report_period(today: date) -> tuple[date, date, list[date]]:
    """Devuelve el año del reporte y meses completos; fin es exclusivo."""
    year = today.year - 1 if today.month == 1 else today.year
    start = date(year, 1, 1)
    end = date(year + 1, 1, 1) if today.month == 1 else date(year, today.month, 1)
    months = [date(year, month, 1) for month in range(1, 13 if today.month == 1 else today.month)]
    return start, end, months


def station_display_name(name: object, code: int) -> str:
    """Muestra solo el nombre de la estación, sin números ni código."""
    display_name = "Independencia" if code == 3 else str(name or "—")
    display_name = re.sub(r"\d+", "", display_name)
    display_name = re.sub(r"\(\s*\)|\[\s*\]|\{\s*\}", "", display_name)
    return re.sub(r"\s+", " ", display_name).strip(" -–—,;:") or "—"


def fetch_stations_and_counts(connection: pyodbc.Connection, start: date, end: date):
    """Incluye estaciones activas y cualquier estación con historia en el periodo."""
    with connection.cursor() as cursor:
        cursor.execute("""
            SELECT Codigo, Nombre FROM TG.dbo.Estaciones
            WHERE activa=1 AND Codigo NOT IN (0,4,20)
            ORDER BY Codigo
        """)
        stations = {int(code): str(name or f"Estación {code}") for code, name in cursor.fetchall()}
        cursor.execute("""
            SELECT i.estacion_id, YEAR(i.fecha_apertura_mojo), MONTH(i.fecha_apertura_mojo),
                   CASE WHEN i.tipo_terminal IN ('urovo','verifone') THEN 'internas' ELSE 'valeras' END,
                   COUNT(*)
            FROM TG.dbo.inv_ter_incidencias AS i
            WHERE i.fecha_apertura_mojo >= ? AND i.fecha_apertura_mojo < ?
              AND i.estacion_id NOT IN (0,4,20)
              AND i.tipo_terminal IS NOT NULL
            GROUP BY i.estacion_id, YEAR(i.fecha_apertura_mojo), MONTH(i.fecha_apertura_mojo),
                     CASE WHEN i.tipo_terminal IN ('urovo','verifone') THEN 'internas' ELSE 'valeras' END
        """, start, end)
        counts = {}
        for station, year, month, category, count in cursor.fetchall():
            if station is None:
                # El reporte filtra por estación; un ID nulo no tendría enlace equivalente.
                continue
            station = int(station)
            counts[(station, int(year), int(month), category)] = int(count)
            stations.setdefault(station, f"Estación {station}")
        missing = [code for code, name in stations.items() if name == f"Estación {code}"]
        if missing:
            marks = ",".join("?" for _ in missing)
            cursor.execute(f"SELECT Codigo, Nombre FROM TG.dbo.Estaciones WHERE Codigo IN ({marks})", missing)
            for code, name in cursor.fetchall():
                stations[int(code)] = str(name or f"Estación {code}")
    return sorted(stations.items(), key=lambda item: item[0]), counts


def report_link(station: int, category: str, start: date, end: date) -> str:
    base = env_first("TERMINAL_INCIDENT_REPORT_URL", default="http://totalgasonline.net:400/operations/terminal_incident_report")
    parts = urlsplit(base)
    # A configured base URL may have unrelated query values; report filters must
    # come exclusively from this cell to keep the displayed count reproducible.
    old = [(key, value) for key, value in parse_qsl(parts.query, keep_blank_values=True)
           if key not in {"station", "type", "from", "to", "status", "as_of", "month", "assigned"}]
    query = urlencode(old + [("station", station), ("type", category),
                           ("from", start.isoformat()), ("to", end.isoformat())])
    return urlunsplit((parts.scheme, parts.netloc, parts.path, query, parts.fragment))


def month_end(month: date) -> date:
    next_month = date(month.year + 1, 1, 1) if month.month == 12 else date(month.year, month.month + 1, 1)
    return next_month - timedelta(days=1)


def render_bodies(stations, counts, months: list[date], category: str, title: str) -> tuple[str, str, int]:
    start, end = months[0], month_end(months[-1])
    station_rows = []
    text_rows = [f"{title} — incidencias registradas entre {start:%d/%m/%Y} y {end:%d/%m/%Y}",
                 "Conteo por fecha de apertura, sin filtro de estado."]
    column_totals = [0 for _ in months]
    for code, name in stations:
        display_name = station_display_name(name, code)
        numbers = [counts.get((code, month.year, month.month, category), 0) for month in months]
        total = sum(numbers)
        column_totals = [old + value for old, value in zip(column_totals, numbers)]
        station_rows.append({"code": code, "name": display_name, "numbers": numbers, "total": total})

    grand_total = sum(column_totals)
    latest_month = months[-1]
    latest_total = column_totals[-1] if column_totals else 0
    previous_month = months[-2] if len(months) > 1 else None
    previous_total = column_totals[-2] if len(column_totals) > 1 else 0
    if previous_total:
        change = (latest_total - previous_total) / previous_total * 100
        change_label = f"{'+' if change > 0 else ''}{change:.1f}%"
        change_note = f"vs. {MONTHS[previous_month.month - 1]}"
        change_color = "#138a7a" if change >= 0 else "#c04b4b"
    elif latest_total:
        change_label, change_note, change_color = "Nuevo", f"vs. {MONTHS[previous_month.month - 1] if previous_month else 'mes anterior'}", "#138a7a"
    else:
        change_label, change_note, change_color = "0%", f"vs. {MONTHS[previous_month.month - 1] if previous_month else 'mes anterior'}", "#62788a"
    with_incidents = sum(1 for row in station_rows if row["total"] > 0)
    station_count = len(station_rows)
    max_month = max([latest_total, previous_total, 1])
    compared_total = latest_total + previous_total
    top_rows = sorted((row for row in station_rows if row["total"] > 0), key=lambda row: (-row["total"], row["name"].casefold()))[:6]
    ranking_rows = []
    for place, row in enumerate(top_rows, 1):
        bar_width = round(row["total"] / max((top_rows[0]["total"] if top_rows else 1), 1) * 100)
        ranking_rows.append(
            f'<tr><td style="padding:8px 9px;color:#6b8293;width:28px;border-bottom:1px solid #e6edf1">{place}</td>'
            f'<td style="padding:8px 9px;border-bottom:1px solid #e6edf1">{escape(row["name"])}</td>'
            f'<td style="padding:8px 9px;text-align:right;font-weight:bold;color:#174a68;border-bottom:1px solid #e6edf1">{row["total"]}</td>'
            f'<td style="padding:8px 9px;width:38%;border-bottom:1px solid #e6edf1"><table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr>'
            f'<td width="{bar_width}%" height="8" bgcolor="#4d91ad"></td><td bgcolor="#edf2f4"></td></tr></table></td></tr>'
        )

    headers = "".join(f'<th style="padding:8px 7px;background:#194b64;color:#fff;font-size:11px">{MONTHS[m.month-1]}</th>' for m in months)
    html_rows = []
    sorted_rows = sorted(station_rows, key=lambda row: (-row["total"], row["name"].casefold()))
    for row in sorted_rows:
        cells = []
        for month, value in zip(months, row["numbers"]):
            url = escape(report_link(row["code"], category, month, month_end(month)), quote=True)
            label = f'<a href="{url}" style="color:#176b92;text-decoration:underline">{value}</a>' if value else ""
            cells.append(f'<td style="padding:6px 5px;text-align:center;border-bottom:1px solid #e5ecef">{label}</td>')
        url = escape(report_link(row["code"], category, start, end), quote=True)
        total_label = f'<a href="{url}" style="color:#174a68;text-decoration:none;font-weight:bold">{row["total"]}</a>'
        html_rows.append(f'<tr><td style="padding:6px 9px;border-bottom:1px solid #e5ecef;font-weight:600">{escape(row["name"])}</td>'
                         + "".join(cells) + f'<td style="padding:6px;text-align:center;background:#edf4f6;border-bottom:1px solid #dce6e9">{total_label}</td></tr>')
        text_rows.append(f"{row['name']} | " + " | ".join(map(str, row["numbers"])) + f" | {row['total']}")
    total_cells = "".join(
        f'<td style="padding:7px;text-align:center;font-weight:bold;background:#edf4f6">'
        f'<a href="{escape(report_link(0, category, month, month_end(month)), quote=True)}">{value}</a></td>'
        for month, value in zip(months, column_totals)
    )
    grand_total_url = escape(report_link(0, category, start, end), quote=True)
    html_rows.append(
        f'<tr><th style="padding:8px;text-align:left;background:#dcebf0;color:#174a68">Total</th>{total_cells}'
        f'<th style="background:#dcebf0"><a style="color:#174a68" href="{grand_total_url}">{grand_total}</a></th></tr>'
    )
    text_rows.append("Total | " + " | ".join(map(str, column_totals)) + f" | {grand_total}")
    recent_bars = []
    for label, value, color in ((MONTHS[previous_month.month - 1] if previous_month else "Anterior", previous_total, "#347797"),
                                (MONTHS[latest_month.month - 1], latest_total, "#138a7a")):
        width = round(value / max_month * 100)
        recent_bars.append(
            f'<tr><td colspan="2" style="padding:5px 0 2px;font-size:12px;color:#425c6d">{label}<strong style="float:right">{value}</strong></td></tr>'
            f'<tr><td colspan="2" style="padding-bottom:8px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr>'
            f'<td width="{width}%" height="11" bgcolor="{color}"></td><td bgcolor="#edf2f4"></td></tr></table></td></tr>'
        )
    distribution = []
    for label, value, color in ((MONTHS[previous_month.month - 1] if previous_month else "Anterior", previous_total, "#347797"),
                                (MONTHS[latest_month.month - 1], latest_total, "#138a7a")):
        share = value / compared_total * 100 if compared_total else 0
        width = round(share)
        distribution.append(
            f'<tr><td style="padding:6px 0;font-size:12px;color:#425c6d">{label}</td><td style="padding:6px 0;text-align:right;font-weight:bold">{share:.1f}%</td></tr>'
            f'<tr><td colspan="2" style="padding-bottom:7px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr>'
            f'<td width="{width}%" height="10" bgcolor="{color}"></td><td bgcolor="#edf2f4"></td></tr></table></td></tr>'
        )
    older_total = max(0, grand_total - compared_total)
    text_rows.insert(2, f"Resumen: {grand_total} incidencias acumuladas; {with_incidents} de {station_count} estaciones con incidencias; {latest_total} en {MONTHS[latest_month.month - 1]}; variación {change_label}.")
    text_rows.insert(3, "Estación | " + " | ".join(MONTHS[m.month-1] for m in months) + " | Total")
    cards = [
        (str(grand_total), "Incidencias acumuladas", "#174a68"),
        (f"{with_incidents} / {station_count}", "Estaciones con incidencias", "#174a68"),
        (str(latest_total), f"Incidencias en {MONTHS[latest_month.month - 1]}", "#174a68"),
        (change_label, f"Variación vs. {MONTHS[previous_month.month - 1] if previous_month else 'mes anterior'}", change_color),
    ]
    card_cells = "".join(
        f'<td width="25%" valign="top" style="padding:12px 12px;background:#f1f6f7;border:1px solid #dce8eb;border-radius:7px">'
        f'<div style="font-size:25px;line-height:30px;font-weight:700;color:{color}">{value}</div>'
        f'<div style="padding-top:3px;font-size:11px;color:#62788a">{label}</div></td>'
        for value, label, color in cards
    )
    older_note = f"Enero a {MONTHS[months[-3].month - 1]}: {older_total} incidencias." if len(months) > 2 else "No hay meses previos en el periodo."
    html = (f'<!doctype html><html lang="es"><body style="margin:0;padding:20px 12px;background:#f4f7f8;font-family:Arial,sans-serif;color:#17445e">'
            f'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:1000px;margin:0 auto;background:#fff"><tr><td style="padding:17px 22px 11px">'
            f'<table role="presentation" width="100%"><tr><td><img src="http://totalgasonline.net:400/_assets/images/logos/logo_TotalGas_hor.png" width="205" alt="TotalGas Gasolineras" style="display:block;width:205px;max-width:100%;height:auto;border:0"></td>'
            f'<td align="right" style="font-size:10px;letter-spacing:.06em;color:#728391">CONTROL OPERATIVO<br>REPORTE AUTOMÁTICO</td></tr></table>'
            f'<div style="height:3px;background:#174a68;margin:13px 0 15px"></div>'
            f'<div style="font-size:11px;font-weight:bold;letter-spacing:.12em;text-transform:uppercase;color:#168b7b">Seguimiento de equipos</div>'
            f'<h1 style="margin:6px 0 5px;font-size:23px;line-height:29px;color:#174a68">Incidencias {escape(title)} — {start.year}</h1>'
            f'<div style="font-size:12px;line-height:19px;color:#62788a">Concentrado de incidencias por fecha de apertura, sin filtro de estado.<br>Periodo: <strong>{start:%d/%m/%Y} al {end:%d/%m/%Y}</strong></div>'
            f'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:19px"><tr><td style="padding-bottom:6px;border-bottom:1px solid #dce6e9"><strong style="font-size:16px">Resumen</strong></td>'
            f'<td align="right" style="padding-bottom:6px;border-bottom:1px solid #dce6e9;font-size:11px;color:#728391">Corte al {end.day} de {MONTH_NAMES[end.month - 1]} de {end.year}</td></tr></table>'
            f'<table role="presentation" width="100%" cellspacing="6" cellpadding="0" style="margin:5px -6px 0"><tr>{card_cells}</tr></table>'
            f'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:12px"><tr><td style="padding-bottom:6px;border-bottom:1px solid #dce6e9"><strong style="font-size:16px">Comportamiento mensual</strong></td>'
            f'<td align="right" style="padding-bottom:6px;border-bottom:1px solid #dce6e9;font-size:11px;color:#728391">Incidencias registradas por mes</td></tr></table>'
            f'<table role="presentation" width="100%" cellspacing="10" cellpadding="0" style="margin:0 -10px"><tr>'
            f'<td width="50%" valign="top" style="padding:12px;border:1px solid #dce6e9;border-radius:7px"><strong style="font-size:13px">Comparativo {MONTHS[previous_month.month - 1] if previous_month else "anterior"} – {MONTHS[latest_month.month - 1]}</strong>'
            f'<table role="presentation" width="100%" cellspacing="0" cellpadding="0">{"".join(recent_bars)}</table>'
            f'<div style="padding:7px 9px;background:#edf6f4;border-radius:4px;font-size:11px;color:{change_color}"><strong>{change_label}</strong> incidencias {change_note}</div></td>'
            f'<td width="50%" valign="top" style="padding:12px;border:1px solid #dce6e9;border-radius:7px"><strong style="font-size:13px">Distribución del acumulado</strong>'
            f'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:7px">{"".join(distribution)}</table>'
            f'<div style="padding:7px 9px;background:#f1f6f7;border-radius:4px;font-size:11px;color:#62788a">{escape(older_note)}</div></td>'
            f'</tr></table>'
            f'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:10px"><tr><td style="padding-bottom:6px;border-bottom:1px solid #dce6e9"><strong style="font-size:16px">Estaciones con más incidencias</strong></td>'
            f'<td align="right" style="padding-bottom:6px;border-bottom:1px solid #dce6e9;font-size:11px;color:#728391">Ranking acumulado del periodo</td></tr></table>'
            f'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:5px;border:1px solid #dce6e9;border-radius:7px"><tbody>{"".join(ranking_rows) or "<tr><td style=\"padding:12px\">Sin incidencias en el periodo.</td></tr>"}'
            f'<tr><td colspan="4" style="padding:8px;background:#f1f6f7;font-size:11px;color:#62788a">{sum(row["total"] for row in top_rows)} de {grand_total} incidencias están en las estaciones mostradas.</td></tr></tbody></table>'
            f'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:17px"><tr><td style="padding-bottom:6px;border-bottom:1px solid #dce6e9"><strong style="font-size:16px">Histórico mensual por estación</strong></td>'
            f'<td align="right" style="padding-bottom:6px;border-bottom:1px solid #dce6e9;font-size:11px;color:#728391">{station_count} estaciones · Ene–{MONTHS[latest_month.month - 1]} · {start.year}</td></tr></table>'
            f'<p style="margin:7px 0;font-size:11px;color:#62788a">Las celdas vacías indican que no se registraron incidencias; seleccione una cantidad para consultar su detalle.</p>'
            f'<table width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;font-size:11px"><thead><tr><th align="left" style="padding:8px;background:#194b64;color:#fff">Estación</th>{headers}'
            f'<th style="padding:8px;background:#194b64;color:#fff">Total</th></tr></thead><tbody>{"".join(html_rows)}</tbody></table>'
            f'<p style="margin:8px 0 0;font-size:10px;color:#728391">Los conteos enlazados abren las incidencias de la estación y periodo seleccionados.</p>'
            f'</td></tr></table></body></html>')
    return html, "\n".join(text_rows), grand_total


def send_message(to: list[str], subject: str, plain: str, html: str, dry_run: bool, total: int) -> None:
    if not to:
        raise RuntimeError("La lista de destinatarios está vacía")
    message = EmailMessage()
    message["From"] = env_first("SMTP_FROM", "EMAIL_FROM", default="no-reply@totalgas.com")
    message["To"] = ", ".join(to)
    message["Subject"] = subject
    message.set_content(plain)
    message.add_alternative(html, subtype="html")
    if dry_run:
        print(f"DRY-RUN: {subject} -> {message['To']} ({total} incidencias)")
        return
    host = env_first("SMTP_HOST", "EMAIL_SMTP_HOST", default="smtp-relay.gmail.com")
    port = int(env_first("SMTP_PORT", "EMAIL_SMTP_PORT", default="587"))
    with smtplib.SMTP(host, port, timeout=30) as smtp:
        smtp.ehlo()
        smtp.starttls()
        smtp.ehlo()
        smtp.send_message(message)


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--dry-run", action="store_true", help="consulta sin enviar correos")
    args = parser.parse_args()
    load_env_file()
    today = datetime.now(LOCAL_TIMEZONE).date()
    start, end, months = report_period(today)
    try:
        with db_connection() as connection:
            stations, counts = fetch_stations_and_counts(connection, start, end)
        for category, title, recipient_var in CATEGORIES:
            html, plain, total = render_bodies(stations, counts, months, category, title)
            subject = f"Incidencias mensuales {title} — {start.year} hasta {MONTHS[months[-1].month-1]}"
            recipients = [address.strip() for address in os.environ.get(recipient_var, "daniel.ramirez@totalgas.com").split(",") if address.strip()]
            send_message(recipients, subject, plain, html, args.dry_run, total)
        return 0
    except Exception as exc:
        print(f"ERROR: {exc}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
