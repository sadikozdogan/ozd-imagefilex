/** Local PDF export. No upload or server-side conversion. */
(function () {
	'use strict';

	const MAX_INPUT = 32 * 1024 * 1024;
	const MAX_OUTPUT = 64 * 1024 * 1024;
	const MAX_PAGES = 25;
	const MAX_PIXELS = 6 * 1000 * 1000;
	const options = window.ozdemagImageFileXPdf;
	const template = (value, ...parts) => value.replace(/%([123])\$d/g, (_, index) => parts[Number(index) - 1]);

	function init() {
		const form = document.querySelector('#ozdemag-imagefilex-pdf-form');
		if (!form || form.dataset.bound || !options) {
			return;
		}
		form.dataset.bound = '1';
		const input = form.querySelector('#ozdemag-pdf-file');
		const start = form.querySelector('#ozdemag-pdf-start');
		start.disabled = false;
		const cancel = form.querySelector('#ozdemag-pdf-cancel');
		const results = document.querySelector('#ozdemag-pdf-results');
		const status = document.querySelector('#ozdemag-pdf-status');
		const pageList = document.querySelector('#ozdemag-pdf-pages');
		const zip = document.querySelector('#ozdemag-pdf-zip');
		let zipLink = null;
		let urls = [];
		let current = null;
		let ready = [];

		const clear = () => {
			urls.forEach((url) => URL.revokeObjectURL(url));
			urls = [];
			if (zipLink) {
				zipLink.remove();
				zipLink = null;
			}
			ready = [];
			pageList.replaceChildren();
			results.hidden = true;
			zip.hidden = true;
		};
		const linkFor = (blob, filename, label) => {
			const link = document.createElement('a');
			const url = URL.createObjectURL(blob);
			urls.push(url);
			link.href = url;
			link.download = filename;
			link.textContent = label;
			return link;
		};
		const setBusy = (busy) => {
			form.setAttribute('aria-busy', String(busy));
			start.disabled = busy;
			cancel.hidden = !busy;
			input.disabled = busy;
			form.querySelectorAll('select').forEach((select) => { select.disabled = busy; });
		};
		const fail = (key) => new Error(options[key]);
		cancel.addEventListener('click', () => {
			if (!current) {
				return;
			}
			current.cancelled = true;
			if (current.render) {
				current.render.cancel();
			}
			if (current.stopLoading && !current.document) {
				current.stopLoading();
			}
		});
		zip.addEventListener('click', async () => {
			if (zip.disabled || !ready.length) {
				return;
			}
			if (zipLink) {
				zipLink.click();
				zipLink.focus();
				return;
			}
			const files = ready.slice();
			const zipName = zip.dataset.filename;
			zip.disabled = true;
			start.disabled = true;
			try {
				const fflate = await import(options.zipModule);
				const entries = Object.create(null);
				for (const { blob, filename } of files) {
					entries[filename] = new Uint8Array(await blob.arrayBuffer());
				}
				const payload = fflate.zipSync(entries, { level: 0 });
				zipLink = linkFor(new Blob([payload], { type: 'application/zip' }), zipName, options.zip);
				zipLink.className = 'button';
				results.append(zipLink);
				zip.hidden = true;
				zipLink.click();
				zipLink.focus();
				status.textContent = options.zipReady;
			} catch {
				status.textContent = options.zipError;
				zip.focus();
			} finally {
				start.disabled = false;
				zip.disabled = false;
			}
		});
		form.addEventListener('submit', async (event) => {
			event.preventDefault();
			if (current || zip.disabled) {
				return;
			}
			clear();
			const file = input.files[0];
			const format = form.querySelector('#ozdemag-pdf-format').value;
			const edgeValue = Number(form.querySelector('#ozdemag-pdf-edge').value);
			const edge = [1200, 1800, 2400].includes(edgeValue) ? edgeValue : 1800;
			const mime = format === 'jpg' ? 'image/jpeg' : 'image/png';
			const stem = (file ? file.name.replace(/\.pdf$/i, '') : '').replace(/[<>:"/\\|?*\u0000-\u001f]/g, '-').slice(0, 80).trim() || 'pdf';
			const job = { cancelled: false };
			const canvas = document.createElement('canvas');
			let totalBytes = 0;
			let message;
			current = job;
			setBusy(true);
			status.textContent = options.loading;
			cancel.focus();

			try {
				if (!file || file.size === 0 || file.size > MAX_INPUT) {
					throw fail('fileLimit');
				}
				const signature = new TextDecoder().decode(await file.slice(0, 1024).arrayBuffer());
				if (!signature.includes('%PDF-')) {
					throw fail('invalidPdf');
				}
				if (new URL(options.vendor, location.href).origin !== location.origin || new URL(options.zipModule, location.href).origin !== location.origin) {
					throw fail('sameOrigin');
				}
				const pdfjs = await import(options.pdfModule);
				if (job.cancelled) {
					throw fail('cancelled');
				}
				pdfjs.GlobalWorkerOptions.workerSrc = options.worker;
				const bytes = new Uint8Array(await file.arrayBuffer());
				if (job.cancelled) { throw fail('cancelled'); }
				job.loading = pdfjs.getDocument({
					data: bytes,
					cMapUrl: options.vendor + 'cmaps/',
					cMapPacked: true,
					standardFontDataUrl: options.vendor + 'standard_fonts/',
					wasmUrl: options.vendor + 'wasm/',
					iccUrl: options.vendor + 'iccs/',
					enableXfa: false,
					isEvalSupported: false,
					isOffscreenCanvasSupported: false,
					maxImageSize: 40 * 1000 * 1000,
					canvasMaxAreaInBytes: MAX_PIXELS * 4,
				});
				job.loading.onPassword = () => {
					job.password = true;
					throw fail('password');
				};
				const abort = new Promise((_, reject) => { job.stopLoading = () => reject(fail('cancelled')); });
				job.document = await Promise.race([job.loading.promise, abort]);
				const pageCount = job.document.numPages;
				if (!Number.isInteger(pageCount) || pageCount < 1 || pageCount > MAX_PAGES) {
					throw fail('pageLimit');
				}
				zip.dataset.filename = stem + '-pages.zip';
				for (let number = 1; number <= pageCount; number++) {
					if (job.cancelled) {
						throw fail('cancelled');
					}
					status.textContent = template(options.progress, number, pageCount);
					const page = await job.document.getPage(number);
					try {
						const original = page.getViewport({ scale: 1 });
						const longEdge = Math.max(original.width, original.height);
						if (!(longEdge > 0 && Number.isFinite(longEdge))) {
							throw fail('pageError');
						}
						const viewport = page.getViewport({ scale: edge / longEdge });
						const width = Math.max(1, Math.round(viewport.width));
						const height = Math.max(1, Math.round(viewport.height));
						if (width * height > MAX_PIXELS) {
							throw fail('pageError');
						}
						canvas.width = width;
						canvas.height = height;
						job.render = page.render({ canvas, viewport, background: '#ffffff', annotationMode: pdfjs.AnnotationMode.ENABLE });
						if (job.cancelled) {
							job.render.cancel();
						}
						await job.render.promise;
						job.render = null;
						const blob = await new Promise((resolve) => canvas.toBlob(resolve, mime, 0.92));
						if (!blob || blob.type !== mime) {
							throw fail('pageError');
						}
						totalBytes += blob.size;
						if (totalBytes > MAX_OUTPUT) {
							throw fail('outputLimit');
						}
						const filename = stem + '-page-' + String(number).padStart(String(pageCount).length, '0') + (format === 'jpg' ? '.jpg' : '.png');
						const item = document.createElement('li');
						item.append(linkFor(blob, filename, template(options.pageDownload, number, width, height)));
						pageList.append(item);
						ready.push({ blob, filename });
					} finally {
						page.cleanup();
					}
				}
				if (job.cancelled) {
					throw fail('cancelled');
				}
				results.hidden = false;
				zip.hidden = ready.length < 2;
				message = template(options.done, ready.length);
			} catch (error) {
				const known = [options.fileLimit, options.invalidPdf, options.pageLimit, options.pageError, options.outputLimit, options.sameOrigin];
				clear();
				message = job.cancelled ? options.cancelled : job.password ? options.password : known.includes(error.message) ? error.message : options.failed;
			} finally {
				if (job.loading && !job.loading.destroyed) {
					await job.loading.destroy().catch(() => {});
				}
				canvas.width = 0;
				canvas.height = 0;
				current = null;
				setBusy(false);
				status.textContent = message;
				if (document.activeElement === cancel || document.activeElement === document.body) {
					(ready.length ? results : start).focus();
				}
			}
		});
	}

	window.ozdemagImageFileXPdfInit = init;
	init();
}());
