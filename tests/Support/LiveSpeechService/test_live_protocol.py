from __future__ import annotations

import unittest
import uuid

from live_protocol import TicketValidationError, sign_ticket, verify_ticket


SECRET = "voice-stream-test-secret-" * 3
ORIGIN = "http://localhost:8000"


def make_claims(**overrides: object) -> dict[str, object]:
    value: dict[str, object] = {
        "iss": "lenya-app",
        "aud": "lenya-local-voice",
        "ver": 1,
        "jti": "0123456789abcdef0123456789abcdef",
        "sid": str(uuid.uuid4()),
        "sub": "42",
        "tenant_id": 7,
        "workspace_id": 12,
        "origin": ORIGIN,
        "iat": 1000,
        "exp": 1045,
    }
    value.update(overrides)
    return value


class LiveVoiceTicketTest(unittest.TestCase):
    def setUp(self) -> None:
        self.used: dict[str, int] = {}

    def verify(self, token: str, *, origin: str = ORIGIN, now: int = 1001):
        return verify_ticket(
            token,
            origin=origin,
            allowed_origins=[ORIGIN],
            secret=SECRET,
            used_jtis=self.used,
            now=now,
        )

    def test_valid_ticket_is_verified_and_consumed_once(self) -> None:
        token = sign_ticket(make_claims(), SECRET)

        payload = self.verify(token)

        self.assertEqual(payload["sub"], "42")
        self.assertEqual(payload["tenant_id"], 7)
        self.assertEqual(payload["workspace_id"], 12)
        self.assertEqual(len(self.used), 1)

        with self.assertRaises(TicketValidationError):
            self.verify(token, now=1002)

    def test_invalid_signature_is_rejected(self) -> None:
        token = sign_ticket(make_claims(), SECRET)
        payload, signature = token.split(".", 1)
        altered_signature = ("A" if signature[0] != "A" else "B") + signature[1:]
        altered = payload + "." + altered_signature

        with self.assertRaises(TicketValidationError):
            self.verify(altered)

    def test_expired_ticket_is_rejected(self) -> None:
        token = sign_ticket(make_claims(), SECRET)

        with self.assertRaises(TicketValidationError):
            self.verify(token, now=1045)

    def test_unapproved_or_mismatched_origin_is_rejected(self) -> None:
        token = sign_ticket(make_claims(), SECRET)

        with self.assertRaises(TicketValidationError):
            self.verify(token, origin="https://attacker.example")

    def test_ticket_with_excessive_ttl_is_rejected(self) -> None:
        token = sign_ticket(make_claims(exp=1200), SECRET)

        with self.assertRaises(TicketValidationError):
            self.verify(token)

    def test_workspace_scope_without_tenant_is_rejected(self) -> None:
        token = sign_ticket(make_claims(tenant_id=None, workspace_id=12), SECRET)

        with self.assertRaises(TicketValidationError):
            self.verify(token)

    def test_short_shared_secret_is_rejected(self) -> None:
        with self.assertRaises(TicketValidationError):
            sign_ticket(make_claims(), "short")

        token = sign_ticket(make_claims(), SECRET)
        with self.assertRaises(TicketValidationError):
            verify_ticket(
                token,
                origin=ORIGIN,
                allowed_origins=[ORIGIN],
                secret="short",
                used_jtis=self.used,
                now=1001,
            )

    def test_expired_replay_entries_are_pruned(self) -> None:
        self.used["old-ticket"] = 1000
        token = sign_ticket(make_claims(), SECRET)

        self.verify(token)
        self.assertNotIn("old-ticket", self.used)


if __name__ == "__main__":
    unittest.main()
