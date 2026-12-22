#!/usr/bin/env python3
"""Coste por issue de los agentes del ciclo, a precio de API, a partir de los transcripts locales de Claude Code.

Uso: consumo.py [AAAA-MM-DD]   (solo los agentes y las sesiones que empiezan desde esa fecha)

Con una suscripción no es una factura: sirve para comparar issues, modelos y configuraciones.
"""
import json
import re
import sys
from collections import defaultdict
from pathlib import Path

# Dólares por millón de tokens: entrada, lectura de caché y salida. Escribir en la caché cuesta la entrada ×1,25 (5 min) o ×2 (1 h).
PRICES = {"opus": (4, 0.20, 20), "sonnet": (2, 0.10, 10)}
ROLES = {"kudos-implementador": "implementador", "kudos-revisor": "revisor"}


def read_usage(transcript):
    """Devuelve (inicio, turnos, coste, modelos). Cada respuesta ocupa varias líneas con el mismo message.id: cuenta la última."""
    start, messages = "", {}
    for line in transcript.open():
        entry = json.loads(line)
        start = start or entry.get("timestamp", "")
        if entry.get("type") == "assistant":
            messages[entry["message"]["id"]] = entry["message"]

    cost, models = 0, set()
    for message in messages.values():
        family = next((name for name in PRICES if name in message["model"]), None)
        if family is None:  # Mensajes sintéticos (cortes por límite de uso) y modelos sin precio.
            continue
        models.add(message["model"].removeprefix("claude-"))
        usage = message["usage"]
        price_in, price_cached, price_out = PRICES[family]
        written = usage.get("cache_creation_input_tokens") or 0
        written_1h = (usage.get("cache_creation") or {}).get("ephemeral_1h_input_tokens") or 0
        cost += (
            (usage.get("input_tokens") or 0) * price_in
            + (usage.get("cache_read_input_tokens") or 0) * price_cached
            + ((written - written_1h) * 1.25 + written_1h * 2) * price_in
            + (usage.get("output_tokens") or 0) * price_out
        ) / 1e6
    return start, len(messages), cost, models


def main():
    since = sys.argv[1] if len(sys.argv) > 1 else ""
    repo = Path(__file__).resolve().parents[4]
    project = Path.home() / ".claude/projects" / re.sub(r"[^A-Za-z0-9]", "-", str(repo))

    issues, sessions = defaultdict(dict), set()
    for meta_file in project.glob("*/subagents/*.meta.json"):
        meta = json.loads(meta_file.read_text())
        role = ROLES.get(meta.get("agentType"))
        number = re.search(r"\d+", meta.get("description", ""))
        if not role or not number:
            continue
        start, turns, cost, models = read_usage(meta_file.with_name(meta_file.name.replace(".meta.json", ".jsonl")))
        if start < since:
            continue
        sessions.add(meta_file.parents[1])
        row = issues[int(number[0])].setdefault(role, [0, 0, set()])
        row[0] += cost
        row[1] += turns
        row[2] |= models

    if not issues:
        sys.exit("No hay agentes del ciclo en ese periodo.")

    print(f"{'issue':>6} {'implementador':>20} {'revisor':>20}   modelos")
    for number, roles in sorted(issues.items()):
        cells = [f"{roles[r][0]:.2f} $ ({roles[r][1]} t.)" if r in roles else "-" for r in ROLES.values()]
        print(f"{number:>6} {cells[0]:>20} {cells[1]:>20}   {', '.join(sorted(set().union(*(r[2] for r in roles.values()))))}")

    # Las sesiones enteras: incluyen lo que el humano haya pedido en ellas aparte del ciclo.
    totals = [sum(roles[r][0] for roles in issues.values() if r in roles) for r in ROLES.values()]
    totals.append(sum(read_usage(session.with_suffix(".jsonl"))[2] for session in sessions))
    per_issue = [total / len(issues) for total in totals]
    print(
        f"\nMedia de {len(issues)} issues: implementador {per_issue[0]:.2f} $ · revisor {per_issue[1]:.2f} $ · "
        f"sesión principal {per_issue[2]:.2f} $ · total {sum(per_issue):.2f} $"
    )


if __name__ == "__main__":
    main()
