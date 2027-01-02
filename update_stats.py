#!/usr/bin/env python3
"""
Atualiza os números de seguidores da página de links.

    python3 update_stats.py --tiktok 50208 --instagram 99475 --youtube 14600
    python3 update_stats.py --facebook 133000          # Facebook é manual

Cada rede é tratada em separado:
  1. Valor ausente, 0, não numérico ou menor que 80% do anterior NÃO entra: a
     rede fica com o último número bom e as outras seguem normalmente.
     --force aceita uma queda real (vale para os valores informados na chamada).
  2. stats.json (lido pela página e pelo site) ganha, além dos campos de sempre,
     "facebook", "atualizado_em" (última leitura aceita de cada rede) e
     "mudou_em" (última vez que o número mudou). "total" soma as 4 redes.
  3. Rede parada sai no fim como linha "AVISO:" (a rotina repassa ao Diego).
  4. Atualiza os números fixos de reserva do index.html.

Sai com 0 se gravou, 3 se nada mudou, 2 se nenhum valor informado foi aceito
(nada gravado), 1 em erro. Não faz git — quem chama decide commitar.
"""
import argparse
import json
import re
import sys
from datetime import date
from pathlib import Path

HERE = Path(__file__).resolve().parent
STATS = HERE / "stats.json"
HTML = HERE / "index.html"
NETWORKS = ("tiktok", "instagram", "youtube", "facebook")
AUTOMATICAS = ("tiktok", "instagram", "youtube")  # vêm da rotina diária; Facebook é manual
MIN_RATIO = 0.80  # queda maior que 20% numa semana = provavelmente erro de API
# Dias sem leitura aceita até avisar. Facebook é manual: pede conferência mensal.
SEM_LEITURA = {"tiktok": 2, "instagram": 2, "youtube": 2, "facebook": 35}
# Dias com o número idêntico até avisar (conexão caída no Windsor repete o valor antigo).
# YouTube fica de fora: a API arredonda (15.500) e o número repete por semanas.
SEM_MUDAR = {"tiktok": 2, "instagram": 2}


def fmt_k(n: int) -> str:
    """136282 -> '136,3K' (vírgula pt-BR, 1 casa decimal)."""
    return f"{n / 1000:.1f}K".replace(".", ",")


def fmt_total(n: int) -> str:
    """213554 -> '+213 mil'."""
    return f"+{int(n) // 1000} mil"


def load_prev() -> dict:
    if STATS.exists():
        try:
            return json.loads(STATS.read_text(encoding="utf-8"))
        except json.JSONDecodeError:
            pass
    return {}


def inteiro(bruto) -> int | None:
    """Aceita só inteiro ('91033' ou '91033.0'). 'nan', '', '91.033' -> None."""
    m = re.fullmatch(r"\s*(\d+)(?:\.0)?\s*", str(bruto))
    return int(m.group(1)) if m else None


def aplicar(brutos: dict, prev: dict, force: bool, hoje: str):
    """Junta os valores novos com o stats.json anterior, rede por rede."""
    new: dict = {}
    atualizado = dict(prev.get("atualizado_em") or {})
    mudou = dict(prev.get("mudou_em") or {})
    aceitas, problemas = [], []
    for net in NETWORKS:
        p = prev.get(net) if isinstance(prev.get(net), int) and prev.get(net) > 0 else None
        # stats.json antigo só tinha uma data, que vale como leitura das 3 automáticas
        if p and net in AUTOMATICAS and net not in atualizado and prev.get("updated"):
            atualizado[net] = prev["updated"]
        v = None
        if brutos.get(net) is not None:
            v = inteiro(brutos[net])
            if v is None or v <= 0:
                problemas.append(f"{net}: valor inválido {brutos[net]!r}")
                v = None
            elif p and v < p * MIN_RATIO and not force:
                problemas.append(
                    f"{net}: {v} é menor que {MIN_RATIO:.0%} do anterior ({p}); "
                    "confira e use --force se for real"
                )
                v = None
        elif net in AUTOMATICAS:
            problemas.append(f"{net}: não informado")
        if v is not None:
            aceitas.append(net)
            atualizado[net] = hoje
            # número igual e sem histórico: não inventa data de mudança
            if v != p:
                mudou[net] = hoje
            new[net] = v
        elif p:
            new[net] = p
    new["total"] = sum(new.get(net, 0) for net in NETWORKS)
    new["atualizado_em"] = {n: atualizado[n] for n in NETWORKS if n in atualizado}
    new["mudou_em"] = {n: mudou[n] for n in NETWORKS if n in mudou}
    return new, aceitas, problemas


def avisos(dados: dict, hoje: date) -> list[str]:
    def dias(data):
        try:
            return (hoje - date.fromisoformat(data)).days
        except (TypeError, ValueError):
            return None

    saida = []
    for net in NETWORKS:
        if net not in dados:
            saida.append(f"{net}: sem nenhum número bom guardado")
            continue
        lido = (dados.get("atualizado_em") or {}).get(net)
        mudou = (dados.get("mudou_em") or {}).get(net)
        d, m = dias(lido), dias(mudou)
        if d is not None and d > SEM_LEITURA[net]:
            saida.append(f"{net}: sem leitura há {d} dias (desde {lido}); segue {dados[net]}")
        elif net in SEM_MUDAR and m is not None and m > SEM_MUDAR[net]:
            saida.append(f"{net}: parado em {dados[net]} há {m} dias (desde {mudou}); confira a conexão no Windsor")
    return saida


def patch_html(html: str, new: dict) -> str:
    for net in NETWORKS:
        if net not in new:
            continue
        n = new[net]
        pattern = re.compile(
            r'(<span class="proof-number[^"]*" data-network="' + net + r'" data-target=")'
            r'\d+(">)[^<]*(</span>)'
        )
        html, count = pattern.subn(
            lambda m: f"{m.group(1)}{n}{m.group(2)}{fmt_k(n)}{m.group(3)}", html
        )
        if count > 1 or (count == 0 and net in AUTOMATICAS):
            raise RuntimeError(f"index.html: esperava 1 bloco para {net}, achei {count}")

    html, count = re.subn(
        r'(<strong id="reach-total"[^>]*>)[^<]*(</strong>)',
        lambda m: f"{m.group(1)}{fmt_total(new['total'])} seguidores{m.group(2)}",
        html,
    )
    if count != 1:
        raise RuntimeError(f"index.html: esperava 1 <strong id=\"reach-total\">, achei {count}")
    return html


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    for net in NETWORKS:
        ap.add_argument(f"--{net}", help=f"seguidores atuais no {net}" + (" (manual, opcional)" if net == "facebook" else ""))
    ap.add_argument("--views", help="views nos últimos 30 dias (IG+TikTok+YouTube) — opcional, vai só para o stats.json")
    ap.add_argument("--alcance", help="contas únicas alcançadas no Instagram em 90 dias — opcional, vai só para o stats.json")
    ap.add_argument("--force", action="store_true", help="ignora a trava de queda > 20%%")
    ap.add_argument("--dry-run", action="store_true", help="só mostra o que faria")
    args = ap.parse_args()

    prev = load_prev()
    hoje = date.today()
    new, aceitas, problemas = aplicar({n: getattr(args, n) for n in NETWORKS}, prev, args.force, hoje.isoformat())
    for p in problemas:
        print(f"IGNORADO {p} — mantido o último número bom", file=sys.stderr)

    # views/alcance (lidos pelo site principal): se não vierem, mantém os anteriores
    extras = {"views_30d": inteiro(args.views), "reach_90d": inteiro(args.alcance)}
    for chave, v in extras.items():
        new[chave] = v if v else int(prev.get(chave) or 0)
    lidas = any(n in aceitas for n in AUTOMATICAS)
    new["updated"] = hoje.isoformat() if lidas or not prev.get("updated") else prev["updated"]
    new["source"] = "windsor.ai"

    def alertar():
        for a in avisos(new, hoje):
            print("AVISO:", a)

    if not aceitas and not any(extras.values()):
        print("Nenhum valor aceito — nada foi alterado.", file=sys.stderr)
        alertar()
        return 2

    if all(prev.get(k) == v for k, v in new.items()):
        print("Sem mudança — números iguais aos de", prev.get("updated", "?"))
        alertar()
        return 3

    html = patch_html(HTML.read_text(encoding="utf-8"), new)

    def br(n: int) -> str:  # 50208 -> '50.208'
        return f"{n:,}".replace(",", ".")

    for net in NETWORKS:
        if net not in new:
            continue
        p = prev.get(net)
        delta = f" ({new[net] - p:+d})" if isinstance(p, int) else ""
        print(f"  {net:<10} {br(new[net]):>8}  → {fmt_k(new[net])}{delta}")
    print(f"  {'total':<10} {br(new['total']):>8}  → {fmt_total(new['total'])}")
    if new["views_30d"]:
        print(f"  {'views 30d':<10} {br(new['views_30d']):>8}")
    if new["reach_90d"]:
        print(f"  {'alcance90d':<10} {br(new['reach_90d']):>8}")

    if args.dry_run:
        print("(dry-run: nada gravado)")
        alertar()
        return 0

    STATS.write_text(json.dumps(new, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    HTML.write_text(html, encoding="utf-8")
    print("stats.json e index.html atualizados.")
    alertar()
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except RuntimeError as e:
        print("ERRO:", e, file=sys.stderr)
        sys.exit(1)
