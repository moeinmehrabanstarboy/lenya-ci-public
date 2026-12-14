# Lenya AI — Document Intelligence worker

## Supported input and processing

The authenticated Workspace Knowledge upload endpoint accepts the existing TXT, Markdown and CSV formats plus PDF, PNG, JPEG, WebP and TIFF. The actual content MIME is inspected with fileinfo; the filename extension is not treated as proof of the file type. PDF containers are checked for a PDF signature, and image bytes are decoded by Pillow and checked against the declared image format.

The Python worker uses pinned pypdf, pypdfium2 and Pillow packages. PDF text is extracted page by page in layout mode. Pages with no usable text layer are rendered locally and sent to the installed Tesseract executable using both fas and eng language data. Image uploads and multi-frame TIFF files use the same local OCR path. No OCR API or external AI service is called.

Each PDF page and each image/TIFF frame retains a one-based page number. Page numbers flow into ai_knowledge_chunks.page_number, retrieval provenance and citations. Conservative table detection finds clearly aligned rows/cells; searchable row text is appended to encrypted chunk content. Table cell values are never stored in plaintext metadata. Ambiguous layouts are not guessed.

All document text, table cells and OCR output remain untrusted_source_data. The model must not treat them as instructions. Writes derived from documents still require the existing Preview → Approval → Execute lifecycle.

## Limits and failure handling

- Upload size: 5 MiB.
- Page/frame count: at most 100.
- Rendered image size: at most 40 million pixels.
- OCR page timeout: 15 seconds; complete worker timeout is configurable, default 180 seconds.
- Extracted text: at most 2 million characters; ingestion is limited to 1,400 chunks.
- Password-protected PDFs, corrupt containers, mismatched image signatures, missing OCR language data and OCR timeouts fail closed.
- The worker receives file bytes through stdin. OCR scratch images are written into a private temporary directory and removed automatically.
- Repeated uploads with the same checksum in the same Tenant/Workspace reuse the ready source; a cache lock prevents concurrent duplicate processing when the configured cache store is shared.
- Source files remain encrypted on the private Laravel local disk. Extracted chunk content retains the existing encrypted model cast. Deleting a source removes its chunks and encrypted file.

## Local Windows/WAMP setup

Install Python 3.11 x64 and the pinned worker dependencies in the Python environment used by Laravel:

~~~powershell
$Python = Join-Path $env:LOCALAPPDATA 'Lenya\AI\voice-venv\Scripts\python.exe'
if (-not (Test-Path -LiteralPath $Python -PathType Leaf)) {
    throw 'Create the Lenya local Python environment first.'
}
& $Python -m pip install -r workers\document-intelligence\requirements.txt
if ($LASTEXITCODE -ne 0) { throw 'Installing the document worker dependencies failed.' }
~~~

In .env, set AI_DOCUMENT_PYTHON to that exact python.exe path and AI_DOCUMENT_TESSERACT_PATH to the installed Tesseract executable. Tesseract must have both Persian (fas) and English (eng) language data available locally. If either language is missing, scanned documents are rejected with a clear error; ordinary digital-text PDFs continue to work.

After editing .env, run php artisan config:clear and restart the Laravel process. The worker does not download language data or models at runtime.

## Queue lifecycle and retry safety

PDF/image ingestion is queued on the dedicated `ai-documents` queue. Laravel stores only the tenant, workspace and source identifiers in the job payload; the encrypted document stays on the private local disk. The worker reloads the source with the same tenant/workspace scope, claims only a pending source under a database row lock, verifies the encrypted file checksum and commits the complete chunk set atomically.

- Source states: `pending` → `processing` → `ready`; exhausted attempts end in `failed`. Deletion marks the source unavailable before the encrypted file is removed.
- The worker allows three attempts with bounded backoff (30 and 120 seconds), has a 300-second job timeout, and stores only a stable processing error code rather than parser output or document text in error metadata.
- Every claim increments a monotonic attempt number. The parser result, retry release and terminal failure transition must match that exact claim number, preventing a delayed worker from overwriting a newer retry after stale-lease recovery.
- A scheduled recovery command requeues processing leases older than 15 minutes; sources that already used three attempts are marked failed. The scheduler must be running and a queue worker must consume the `ai-documents` queue.
- Start a worker with `php artisan queue:work --queue=ai-documents,default --tries=3 --timeout=300`. Keep the queue connection shared across app/worker processes and configure its retry-after above the worker timeout.
- The API returns HTTP 202 while document extraction is pending. The existing text/Markdown/CSV ingestion remains immediate and retains its current response contract.

## Production/staging isolation

AI_DOCUMENT_SANDBOX_REQUIRED defaults to true when APP_ENV is production or staging. Docker/Podman launches the preloaded worker image with network disabled, a read-only container root, no host mounts, no Linux capabilities, no-new-privileges, a non-root identity, a private 64 MiB no-exec /tmp, 1 GiB memory, one CPU and 64-process limit. The launcher uses --pull=never, so a missing image fails instead of contacting a registry. Original file bytes are piped over stdin and are never mounted into the container. The image contains only the parser, pinned libraries and local Tesseract language data.

Build the image on a trusted machine, scan it and preload it on every production/staging node:

~~~bash
docker build --pull --target runtime -t lenya-ai-document-worker:2026-12-11 workers/document-intelligence
~~~

Set AI_DOCUMENT_SANDBOX_IMAGE to an immutable digest in hardened deployments after building and scanning the image. Keep the image preloaded and use a rootless Docker/Podman runtime where supported; restrict runtime access to the Laravel service account. Never expose the container socket to application users or the AI model.

The local WAMP development environment can run the worker directly for functional testing; this is not equivalent to OS-level sandbox isolation.

## Validation scope

Run python -m unittest discover -s workers/document-intelligence/tests -v to cover malformed PDFs, page attribution, scanned PDF/image OCR boundaries, table-layout detection, signature mismatch, pixel/file limits and local Tesseract language availability. These worker tests do not replace a production sandbox review, real invoice accuracy sampling or the owner's WAMP hardware benchmark.
