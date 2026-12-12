from __future__ import annotations

import io
import shutil
import subprocess
import unittest
from unittest.mock import patch

from PIL import Image
from pypdf import PdfWriter

import worker


class DocumentWorkerTest(unittest.TestCase):
    def make_pdf(self, pages: list[str]) -> bytes:
        writer = PdfWriter()
        for text in pages:
            page = writer.add_blank_page(width=612, height=792)
            if text:
                from pypdf.generic import DecodedStreamObject, DictionaryObject, NameObject
                font = DictionaryObject({
                    NameObject("/Type"): NameObject("/Font"),
                    NameObject("/Subtype"): NameObject("/Type1"),
                    NameObject("/BaseFont"): NameObject("/Helvetica"),
                })
                font_ref = writer._add_object(font)
                page[NameObject("/Resources")] = writer._add_object(DictionaryObject({
                    NameObject("/Font"): DictionaryObject({NameObject("/F1"): font_ref}),
                }))
                stream = DecodedStreamObject()
                stream.set_data(("BT /F1 12 Tf 72 720 Td (" + text + ") Tj ET").encode("ascii"))
                page[NameObject("/Contents")] = writer._add_object(stream)
        output = io.BytesIO()
        writer.write(output)
        return output.getvalue()

    def test_rejects_non_pdf_bytes_even_with_pdf_extension(self):
        with self.assertRaises(worker.DocumentError) as caught:
            worker.extract_document(b"not a pdf", "pdf")
        self.assertEqual("invalid_pdf", caught.exception.code)

    def test_enforces_file_byte_limit_before_parser(self):
        with self.assertRaises(worker.DocumentError) as caught:
            worker.extract_document(b"%PDF-" + (b"x" * 100), "pdf", {"max_file_bytes": 64})
        self.assertEqual("file_size_exceeded", caught.exception.code)

    def test_rejects_unexpected_extension(self):
        with self.assertRaises(worker.DocumentError) as caught:
            worker.extract_document(b"content", "exe")
        self.assertEqual("unsupported_document_type", caught.exception.code)

    def test_table_detector_only_returns_consecutive_rows_with_matching_columns(self):
        tables = worker._detect_tables(
            "Item        Qty       Total\nMilk        2         120\nBread       1         45\n\nA paragraph with  several spaces"
        )
        self.assertEqual(1, len(tables))
        self.assertEqual(
            [["Item", "Qty", "Total"], ["Milk", "2", "120"], ["Bread", "1", "45"]],
            tables[0],
        )

    def test_ocr_engine_requires_persian_and_english_language_data(self):
        class Result:
            returncode = 0
            stdout = "List of available languages (2):\neng\n"

        with patch.object(worker.shutil, "which", return_value="/usr/bin/tesseract"), patch.object(worker.subprocess, "run", return_value=Result()):
            with self.assertRaises(worker.DocumentError) as caught:
                worker._check_ocr_languages("/usr/bin/tesseract")
        self.assertEqual("ocr_languages_unavailable", caught.exception.code)

    def test_image_dimensions_are_checked_before_ocr(self):
        image_bytes = io.BytesIO()
        Image.new("RGB", (20, 20), "white").save(image_bytes, format="PNG")
        with patch.object(worker, "_run_tesseract", side_effect=AssertionError("OCR should not run")):
            with self.assertRaises(worker.DocumentError) as caught:
                worker.extract_document(image_bytes.getvalue(), "png", {"max_image_pixels": 100})
        self.assertEqual("image_dimensions_exceeded", caught.exception.code)

    def test_image_extension_must_match_the_actual_image_signature(self):
        image_bytes = io.BytesIO()
        Image.new("RGB", (40, 40), "white").save(image_bytes, format="PNG")
        with self.assertRaises(worker.DocumentError) as caught:
            worker.extract_document(image_bytes.getvalue(), "jpg")
        self.assertEqual("image_signature_mismatch", caught.exception.code)

    def test_scanned_image_uses_local_persian_english_ocr_and_returns_page_provenance(self):
        image_bytes = io.BytesIO()
        Image.new("RGB", (100, 100), "white").save(image_bytes, format="PNG")
        with patch.object(worker, "_run_tesseract", return_value="Invoice total 1200") as mocked:
            parsed = worker.extract_document(image_bytes.getvalue(), "png")
        mocked.assert_called_once()
        self.assertEqual(1, parsed["metadata"]["page_count"])
        self.assertEqual("image_ocr", parsed["pages"][0]["extraction_method"])
        self.assertEqual(1, parsed["pages"][0]["page_number"])
        self.assertIn("1200", parsed["pages"][0]["text"])

    def test_digital_pdf_extracts_text_with_page_numbers_without_invoking_ocr(self):
        data = self.make_pdf([
            "Invoice Number INV-1200 Total Amount EUR 1200",
            "Receipt Date 2026-12-11 Payment Status Confirmed",
        ])
        with patch.object(worker, "_run_tesseract", side_effect=AssertionError("OCR should not run")):
            parsed = worker.extract_document(data, "pdf")
        self.assertEqual([1, 2], [page["page_number"] for page in parsed["pages"]])
        self.assertEqual(["pdf_text", "pdf_text"], [page["extraction_method"] for page in parsed["pages"]])
        self.assertIn("INV-1200", parsed["pages"][0]["text"])
        self.assertIn("2026-12-11", parsed["pages"][1]["text"])
        self.assertEqual(0, parsed["metadata"]["ocr_pages"])

    def test_scanned_pdf_uses_ocr_page_by_page_and_preserves_page_numbers(self):
        writer = PdfWriter()
        writer.add_blank_page(width=300, height=300)
        writer.add_blank_page(width=300, height=300)
        data = io.BytesIO()
        writer.write(data)
        with patch.object(worker, "_run_tesseract", side_effect=[
            "Item        Qty       Total\nMilk        2         120",
            "second page receipt",
        ]):
            parsed = worker.extract_document(data.getvalue(), "pdf")
        self.assertEqual([1, 2], [page["page_number"] for page in parsed["pages"]])
        self.assertEqual(1, parsed["metadata"]["table_count"])
        self.assertEqual("Milk", parsed["pages"][0]["tables"][0][1][0])
        self.assertEqual(["pdf_ocr", "pdf_ocr"], [page["extraction_method"] for page in parsed["pages"]])
        self.assertEqual(2, parsed["metadata"]["ocr_pages"])

    def test_scanned_pdf_fails_closed_when_local_ocr_is_unavailable(self):
        writer = PdfWriter()
        writer.add_blank_page(width=300, height=300)
        data = io.BytesIO()
        writer.write(data)
        with patch.object(worker, "_run_tesseract", side_effect=worker.DocumentError("ocr_unavailable", "not available")):
            with self.assertRaises(worker.DocumentError) as caught:
                worker.extract_document(data.getvalue(), "pdf")
        self.assertEqual("ocr_unavailable", caught.exception.code)

    @unittest.skipUnless(shutil.which("tesseract"), "Tesseract is not installed")
    def test_local_tesseract_supports_both_farsi_and_english_language_data(self):
        result = subprocess.run(
            [shutil.which("tesseract"), "--list-langs"],
            capture_output=True,
            text=True,
            timeout=5,
            check=False,
        )
        if not {"fas", "eng"}.issubset(set(result.stdout.splitlines())):
            self.skipTest("Tesseract fas/eng language data is not installed")
        image_bytes = io.BytesIO()
        Image.new("RGB", (120, 80), "white").save(image_bytes, format="PNG")
        self.assertEqual("", worker._run_tesseract(image_bytes.getvalue(), {}, set()))


if __name__ == "__main__":
    unittest.main(verbosity=2)
