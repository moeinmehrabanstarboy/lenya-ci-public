#!/usr/bin/env python3
"""Bounded local-only PDF and image extraction worker for Lenya AI.

One JSON request is read from stdin and one JSON response is written to stdout.
Document bytes are data only. The worker never evaluates or executes document
content. Production/staging must launch it in a network-disabled OS sandbox.
"""
from __future__ import annotations

import base64
import binascii
import hashlib
import io
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import warnings
from typing import Any

from PIL import Image, ImageFile
import pypdfium2 as pdfium
from pypdf import PdfReader

MAX_INPUT_BYTES = 5 * 1024 * 1024
MAX_PAGES = 100
MAX_PIXELS = 40_000_000
MAX_OUTPUT_CHARACTERS = 2_000_000
OCR_THRESHOLD_CHARACTERS = 20
ALLOWED_EXTENSIONS = {"pdf", "png", "jpg", "jpeg", "webp", "tif", "tiff"}
Image.MAX_IMAGE_PIXELS = MAX_PIXELS
ImageFile.LOAD_TRUNCATED_IMAGES = False


class DocumentError(Exception):
    def __init__(self, code: str, message: str):
        super().__init__(message)
        self.code = code


def _limit(value: Any, default: int, minimum: int, maximum: int) -> int:
    try:
        parsed = int(value)
    except (TypeError, ValueError):
        return default
    return max(minimum, min(maximum, parsed))


def _detect_tables(layout_text: str) -> list[list[list[str]]]:
    """Return only conservative, contiguous multi-column table-like rows."""
    table_rows: list[list[str]] = []
    tables: list[list[list[str]]] = []
    expected_columns: int | None = None
    stored_characters = 0

    def flush() -> None:
        nonlocal table_rows, expected_columns, stored_characters
        if len(table_rows) >= 2 and len(tables) < 10:
            tables.append(table_rows)
            stored_characters += sum(len(cell) for row in table_rows for cell in row)
        table_rows = []
        expected_columns = None

    for line in layout_text.splitlines():
        cells = [part.strip()[:300] for part in re.split(r"(?: {2,}|\t+)", line.strip()) if part.strip()]
        if len(cells) < 2 or len(cells) > 16 or stored_characters >= 50_000:
            flush()
            continue
        if expected_columns is None:
            expected_columns = len(cells)
            table_rows = [cells]
        elif len(cells) == expected_columns and len(table_rows) < 50:
            table_rows.append(cells)
        else:
            flush()
            expected_columns = len(cells)
            table_rows = [cells]
    flush()
    return tables


def _tesseract_binary(config: dict[str, Any]) -> str:
    configured = config.get("tesseract_binary", "tesseract")
    if not isinstance(configured, str) or not configured.strip():
        raise DocumentError("ocr_unavailable", "Local OCR is not configured.")
    resolved = shutil.which(configured.strip())
    if resolved is None and os.path.isfile(configured.strip()):
        resolved = configured.strip()
    if resolved is None:
        raise DocumentError("ocr_unavailable", "The local OCR executable is unavailable.")
    return resolved


def _check_ocr_languages(binary: str) -> None:
    try:
        result = subprocess.run(
            [binary, "--list-langs"],
            capture_output=True,
            text=True,
            encoding="utf-8",
            errors="replace",
            timeout=5,
            check=False,
            shell=False,
            env={**os.environ, "OMP_THREAD_LIMIT": "1"},
        )
    except (OSError, subprocess.TimeoutExpired) as exc:
        raise DocumentError("ocr_unavailable", "The local OCR engine could not be started.") from exc

    if result.returncode != 0 or not {"eng", "fas"}.issubset(set(result.stdout.splitlines())):
        raise DocumentError("ocr_languages_unavailable", "Local OCR requires both Persian (fas) and English (eng) language data.")


def _run_tesseract(png_bytes: bytes, config: dict[str, Any], language_checked: set[str]) -> str:
    binary = _tesseract_binary(config)
    if binary not in language_checked:
        _check_ocr_languages(binary)
        language_checked.add(binary)

    timeout = _limit(config.get("ocr_page_timeout_seconds"), 15, 1, 30)
    try:
        with tempfile.TemporaryDirectory(prefix="lenya-ai-doc-") as temporary_directory:
            try:
                os.chmod(temporary_directory, 0o700)
            except OSError:
                pass
            image_path = os.path.join(temporary_directory, "page.png")
            with open(image_path, "xb") as image_file:
                image_file.write(png_bytes)
            try:
                os.chmod(image_path, 0o600)
            except OSError:
                pass
            result = subprocess.run(
                [binary, image_path, "stdout", "-l", "fas+eng", "--oem", "1", "--psm", "6"],
                capture_output=True,
                text=True,
                encoding="utf-8",
                errors="replace",
                timeout=timeout,
                check=False,
                shell=False,
                env={**os.environ, "OMP_THREAD_LIMIT": "1"},
            )
    except subprocess.TimeoutExpired as exc:
        raise DocumentError("ocr_timeout", "Local OCR exceeded the per-page time limit.") from exc
    except OSError as exc:
        raise DocumentError("ocr_unavailable", "The local OCR engine could not process this page.") from exc

    if result.returncode != 0:
        raise DocumentError("ocr_failed", "Local OCR could not process this page.")
    return result.stdout.strip()


def _checked_page_dimensions(width: float, height: float, scale: float, max_pixels: int) -> None:
    pixel_width = int(width * scale + 0.999)
    pixel_height = int(height * scale + 0.999)
    if pixel_width < 1 or pixel_height < 1 or pixel_width * pixel_height > max_pixels:
        raise DocumentError("image_dimensions_exceeded", "A page exceeds the configured image pixel limit.")


def _extract_pdf(data: bytes, config: dict[str, Any], language_checked: set[str]) -> dict[str, Any]:
    if not data.startswith(b"%PDF-"):
        raise DocumentError("invalid_pdf", "The uploaded file is not a valid PDF container.")

    try:
        reader = PdfReader(io.BytesIO(data), strict=True)
        if reader.is_encrypted:
            raise DocumentError("encrypted_pdf_not_supported", "Password-protected PDF files are not supported.")
        page_count = len(reader.pages)
        max_pages = _limit(config.get("max_pages"), MAX_PAGES, 1, MAX_PAGES)
        if page_count < 1 or page_count > max_pages:
            raise DocumentError("page_limit_exceeded", "The PDF page count is outside the allowed limit.")
        renderer = pdfium.PdfDocument(data)
        if len(renderer) != page_count:
            raise DocumentError("invalid_pdf", "The PDF parser and renderer reported inconsistent page counts.")
    except DocumentError:
        raise
    except Exception as exc:
        raise DocumentError("invalid_pdf", "The PDF could not be opened safely.") from exc

    pages: list[dict[str, Any]] = []
    ocr_pages = 0
    table_count = 0
    aggregate_characters = 0
    scale = 2.0  # 144 DPI at PDF's 72-point coordinate scale.
    max_pixels = _limit(config.get("max_image_pixels"), MAX_PIXELS, 1, MAX_PIXELS)

    try:
        for index in range(page_count):
            try:
                pdf_page = reader.pages[index]
                page_text = (pdf_page.extract_text(extraction_mode="layout") or "") if "/Contents" in pdf_page else ""
            except Exception as exc:
                raise DocumentError("pdf_text_extraction_failed", "Text extraction failed on a PDF page.") from exc

            page_text = page_text.replace("\x00", " ").strip()
            tables = _detect_tables(page_text)
            method = "pdf_text"

            if len(page_text) < OCR_THRESHOLD_CHARACTERS:
                render_page = renderer[index]
                width, height = render_page.get_size()
                _checked_page_dimensions(width, height, scale, max_pixels)
                try:
                    bitmap = render_page.render(scale=scale)
                    image = bitmap.to_pil().convert("RGB")
                    if image.width * image.height > max_pixels:
                        raise DocumentError("image_dimensions_exceeded", "A rendered PDF page exceeds the configured pixel limit.")
                    buffer = io.BytesIO()
                    image.save(buffer, format="PNG", optimize=False)
                    page_text = _run_tesseract(buffer.getvalue(), config, language_checked)
                    method = "pdf_ocr"
                    ocr_pages += 1
                    tables = _detect_tables(page_text)
                except DocumentError:
                    raise
                except Exception as exc:
                    raise DocumentError("pdf_render_failed", "A PDF page could not be rendered for local OCR.") from exc
                finally:
                    try:
                        render_page.close()
                    except Exception:
                        pass

            page_text = page_text.strip()
            table_count += len(tables)
            aggregate_characters += len(page_text)
            if aggregate_characters > MAX_OUTPUT_CHARACTERS:
                raise DocumentError("extracted_text_limit_exceeded", "The extracted document text exceeds the configured output limit.")
            pages.append({
                "page_number": index + 1,
                "text": page_text,
                "extraction_method": method,
                "tables": tables,
            })
    finally:
        try:
            renderer.close()
        except Exception:
            pass

    if not any(page["text"] for page in pages):
        raise DocumentError("no_readable_text", "No readable text was found in the PDF.")

    return {
        "pages": pages,
        "metadata": {
            "page_count": page_count,
            "ocr_pages": ocr_pages,
            "table_count": table_count,
            "extraction_method": "mixed" if 0 < ocr_pages < page_count else ("pdf_ocr" if ocr_pages else "pdf_text"),
        },
    }


def _extract_image(data: bytes, extension: str, config: dict[str, Any], language_checked: set[str]) -> dict[str, Any]:
    max_pixels = _limit(config.get("max_image_pixels"), MAX_PIXELS, 1, MAX_PIXELS)
    max_pages = _limit(config.get("max_pages"), MAX_PAGES, 1, MAX_PAGES)
    warnings.simplefilter("error", Image.DecompressionBombWarning)

    try:
        source = Image.open(io.BytesIO(data))
        expected_formats = {
            "png": "PNG", "jpg": "JPEG", "jpeg": "JPEG",
            "webp": "WEBP", "tif": "TIFF", "tiff": "TIFF",
        }
        if expected_formats.get(extension) != (source.format or "").upper():
            raise DocumentError("image_signature_mismatch", "The uploaded image content does not match its file extension.")
        frames = int(getattr(source, "n_frames", 1))
        if frames < 1 or frames > max_pages:
            raise DocumentError("page_limit_exceeded", "The image frame count is outside the allowed limit.")

        pages: list[dict[str, Any]] = []
        aggregate_characters = 0
        for index in range(frames):
            source.seek(index)
            width, height = source.size
            if width < 1 or height < 1 or width * height > max_pixels:
                raise DocumentError("image_dimensions_exceeded", "The uploaded image exceeds the configured pixel limit.")
            frame = source.convert("RGB")
            buffer = io.BytesIO()
            frame.save(buffer, format="PNG", optimize=False)
            extracted = _run_tesseract(buffer.getvalue(), config, language_checked)
            aggregate_characters += len(extracted)
            if aggregate_characters > MAX_OUTPUT_CHARACTERS:
                raise DocumentError("extracted_text_limit_exceeded", "The extracted document text exceeds the configured output limit.")
            pages.append({
                "page_number": index + 1,
                "text": extracted.strip(),
                "extraction_method": "image_ocr",
                "tables": [],
            })
        source.close()
    except DocumentError:
        raise
    except (Image.DecompressionBombError, Image.DecompressionBombWarning) as exc:
        raise DocumentError("image_dimensions_exceeded", "The uploaded image exceeds the configured pixel limit.") from exc
    except Exception as exc:
        raise DocumentError("invalid_image", "The uploaded image could not be decoded safely.") from exc

    if not any(page["text"] for page in pages):
        raise DocumentError("no_readable_text", "No readable text was found in the image.")

    return {
        "pages": pages,
        "metadata": {
            "page_count": len(pages),
            "ocr_pages": len(pages),
            "table_count": 0,
            "extraction_method": "image_ocr",
        },
    }


def extract_document(data: bytes, extension: str, config: dict[str, Any] | None = None) -> dict[str, Any]:
    config = config or {}
    if len(data) < 1 or len(data) > _limit(config.get("max_file_bytes"), MAX_INPUT_BYTES, 1, MAX_INPUT_BYTES):
        raise DocumentError("file_size_exceeded", "The uploaded file is outside the allowed size limit.")
    if extension not in ALLOWED_EXTENSIONS:
        raise DocumentError("unsupported_document_type", "The document type is not supported.")
    language_checked: set[str] = set()
    if extension == "pdf":
        return _extract_pdf(data, config, language_checked)
    return _extract_image(data, extension, config, language_checked)


def main() -> int:
    try:
        raw_request = sys.stdin.buffer.read(MAX_INPUT_BYTES * 2)
        if len(raw_request) >= MAX_INPUT_BYTES * 2:
            raise DocumentError("request_too_large", "The parser request exceeds the allowed size.")
        request = json.loads(raw_request.decode("utf-8"))
        if not isinstance(request, dict):
            raise DocumentError("invalid_request", "The parser request is invalid.")
        encoded = request.get("file_base64")
        extension = request.get("extension")
        if not isinstance(encoded, str) or not isinstance(extension, str):
            raise DocumentError("invalid_request", "The parser request is invalid.")
        try:
            data = base64.b64decode(encoded, validate=True)
        except (binascii.Error, ValueError) as exc:
            raise DocumentError("invalid_request", "The parser request contains invalid file data.") from exc
        if request.get("sha256") != hashlib.sha256(data).hexdigest():
            raise DocumentError("checksum_mismatch", "The parser input integrity check failed.")
        limits = request.get("limits") if isinstance(request.get("limits"), dict) else {}
        result = extract_document(data, extension, limits)
        sys.stdout.write(json.dumps({"ok": True, **result}, ensure_ascii=False, separators=(",", ":")))
        return 0
    except DocumentError as exc:
        sys.stdout.write(json.dumps({
            "ok": False,
            "error": {"code": exc.code, "message": str(exc)},
        }, ensure_ascii=False, separators=(",", ":")))
        return 2
    except Exception:
        sys.stdout.write(json.dumps({
            "ok": False,
            "error": {"code": "parser_internal_error", "message": "The document parser failed unexpectedly."},
        }, separators=(",", ":")))
        return 3


if __name__ == "__main__":
    raise SystemExit(main())
