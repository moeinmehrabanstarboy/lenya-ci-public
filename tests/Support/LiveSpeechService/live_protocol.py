from __future__ import annotations

import base64
import hashlib
import hmac
import json
import re
import time
import uuid
from collections.abc import MutableMapping, Sequence
from typing import Any


class TicketValidationError(ValueError):
    """Raised when a Laravel-issued live voice ticket is invalid."""


MAX_TICKET_TTL_SECONDS = 60
MAX_FUTURE_ISSUED_AT_SECONDS = 5
MAX_USED_TICKETS = 10000
_BASE64_URL_PATTERN = re.compile(r"^[A-Za-z0-9_-]+$")


def _encode_base64_url(value: bytes) -> str:
    return base64.urlsafe_b64encode(value).decode("ascii").rstrip("=")


def _decode_base64_url(value: str) -> bytes:
    if (
        not isinstance(value, str)
        or not value
        or len(value) > 8192
        or not _BASE64_URL_PATTERN.fullmatch(value)
    ):
        raise TicketValidationError("Malformed voice ticket component.")

    padding = "=" * ((4 - len(value) % 4) % 4)
    try:
        return base64.b64decode(
            (value + padding).encode("ascii"),
            altchars=b"-_",
            validate=True,
        )
    except (ValueError, UnicodeEncodeError) as exc:
        raise TicketValidationError("Malformed voice ticket encoding.") from exc


def sign_ticket(claims: dict[str, Any], secret: str) -> str:
    """Create a ticket using Laravel's base64url(JSON) + HMAC-SHA256 contract."""
    if len(secret.encode("utf-8")) < 32:
        raise TicketValidationError("The live voice shared secret is too short.")

    payload = _encode_base64_url(
        json.dumps(
            claims,
            ensure_ascii=False,
            separators=(",", ":"),
        ).encode("utf-8")
    )
    signature = _encode_base64_url(
        hmac.new(
            secret.encode("utf-8"),
            payload.encode("ascii"),
            hashlib.sha256,
        ).digest()
    )

    return payload + "." + signature


def verify_ticket(
    ticket: str,
    *,
    origin: str,
    allowed_origins: Sequence[str],
    secret: str,
    used_jtis: MutableMapping[str, int],
    now: int | None = None,
) -> dict[str, Any]:
    """Verify a one-use, short-lived Laravel voice ticket before accepting audio."""
    if len(secret.encode("utf-8")) < 32:
        raise TicketValidationError("The live voice shared secret is not configured.")

    if not isinstance(ticket, str) or len(ticket) > 12288 or ticket.count(".") != 1:
        raise TicketValidationError("Malformed live voice ticket.")

    payload_part, signature_part = ticket.split(".", 1)
    if not _BASE64_URL_PATTERN.fullmatch(payload_part):
        raise TicketValidationError("Malformed live voice ticket payload.")

    supplied_signature = _decode_base64_url(signature_part)
    expected_signature = hmac.new(
        secret.encode("utf-8"),
        payload_part.encode("ascii"),
        hashlib.sha256,
    ).digest()

    if not hmac.compare_digest(supplied_signature, expected_signature):
        raise TicketValidationError("Invalid live voice ticket signature.")

    try:
        claims = json.loads(_decode_base64_url(payload_part))
    except (json.JSONDecodeError, UnicodeDecodeError) as exc:
        raise TicketValidationError("Invalid live voice ticket payload.") from exc

    if not isinstance(claims, dict):
        raise TicketValidationError("Invalid live voice ticket claims.")

    current_time = int(time.time()) if now is None else int(now)
    issued_at = claims.get("iat")
    expires_at = claims.get("exp")
    session_id = claims.get("sid")
    nonce = claims.get("jti")
    subject = claims.get("sub")
    claim_origin = claims.get("origin")
    tenant_id = claims.get("tenant_id")
    workspace_id = claims.get("workspace_id")

    if (
        claims.get("iss") != "lenya-app"
        or claims.get("aud") != "lenya-local-voice"
        or claims.get("ver") != 1
        or not isinstance(subject, str)
        or not subject.isdigit()
        or int(subject) < 1
        or not isinstance(nonce, str)
        or not re.fullmatch(r"[a-f0-9]{32}", nonce)
        or type(issued_at) is not int
        or type(expires_at) is not int
        or expires_at <= current_time
        or issued_at > current_time + MAX_FUTURE_ISSUED_AT_SECONDS
        or expires_at <= issued_at
        or expires_at - issued_at > MAX_TICKET_TTL_SECONDS
        or not isinstance(claim_origin, str)
        or claim_origin != origin
        or origin not in allowed_origins
    ):
        raise TicketValidationError("Live voice ticket claims are invalid or expired.")

    try:
        parsed_session_id = uuid.UUID(str(session_id))
    except (ValueError, AttributeError) as exc:
        raise TicketValidationError("Invalid live voice session identifier.") from exc

    if str(parsed_session_id) != session_id:
        raise TicketValidationError("Live voice session identifier is not canonical.")

    if tenant_id is not None and (type(tenant_id) is not int or tenant_id < 1):
        raise TicketValidationError("Invalid tenant scope in live voice ticket.")

    if workspace_id is not None and (
        type(workspace_id) is not int or workspace_id < 1 or tenant_id is None
    ):
        raise TicketValidationError("Invalid workspace scope in live voice ticket.")

    for used_nonce, used_expiry in list(used_jtis.items()):
        if used_expiry <= current_time:
            used_jtis.pop(used_nonce, None)

    if nonce in used_jtis:
        raise TicketValidationError("Live voice ticket has already been used.")

    if len(used_jtis) >= MAX_USED_TICKETS:
        raise TicketValidationError("Live voice ticket capacity is temporarily full.")

    used_jtis[nonce] = expires_at
    return claims
