/**
 * OZD ImageFileX admin interactions.
 *
 * @package OZD_ImageFileX
 */

(function () {
	'use strict';

	function setBusy(form, busy) {
		const button = form.querySelector( 'button[type="submit"]' );
		if (button) {
			button.disabled = busy;
		}
		form.setAttribute( 'aria-busy', busy ? 'true' : 'false' );
	}

	function showMessage(target, message) {
		if ( ! target) {
			return;
		}
		target.replaceChildren( document.createTextNode( message ) );
		target.focus();
	}

	function addLink(container, url, text) {
		if ( ! url) {
			return;
		}
		const paragraph  = document.createElement( 'p' );
		const link       = document.createElement( 'a' );
		link.href        = url;
		link.textContent = text;
		link.className   = 'button';
		paragraph.appendChild( link );
		container.appendChild( paragraph );
	}

	function init() {
		const convertForm = document.getElementById( 'ozdemag-imagefilex-convert-form' );
		if (convertForm) {
			const result          = document.getElementById( 'ozdemag-convert-result' );
			const mediaBox        = document.getElementById( 'ozdemag-media-source' );
			const uploadBox       = document.getElementById( 'ozdemag-upload-source' );
			const idsInput        = document.getElementById( 'ozdemag-attachment-ids' );
			const selectionStatus = document.getElementById( 'ozdemag-media-selection' );
			const mediaButton     = document.getElementById( 'ozdemag-select-media' );

			convertForm.querySelectorAll( 'input[name="source_type"]' ).forEach(
				function (radio) {
					radio.addEventListener(
						'change',
						function () {
							const upload     = radio.checked && radio.value === 'upload';
							mediaBox.hidden  = radio.value === 'all' || upload;
							uploadBox.hidden = ! upload;
						}
					);
				}
			);

			if (mediaButton && window.wp && wp.media) {
				mediaButton.addEventListener(
					'click',
					function () {
						const frame = wp.media(
							{
								title: ozdemagImageFileX.choose,
								button: { text: ozdemagImageFileX.use },
								library: { type: 'image' },
								multiple: convertForm.dataset.conversionMode !== 'single'
							}
						);
						frame.on(
							'select',
							function () {
								const selected              = frame.state().get( 'selection' ).toJSON();
								idsInput.value              = selected.map(
									function (item) {
										return item.id; }
								).join( ',' );
								selectionStatus.textContent = ozdemagImageFileX.selected.replace( '%d', selected.length );
							}
						);
						frame.open();
					}
				);
			}

			const compression = document.getElementById( 'ozdemag-compression' );
			const quality     = document.getElementById( 'ozdemag-quality' );
			if (compression && quality) {
				const updateQuality = function () {
					quality.disabled = compression.value === 'lossless';
				};
				compression.addEventListener( 'change', updateQuality );
				updateQuality();
			}

			const preset = document.getElementById( 'ozdemag-social-preset' );
			if (preset) {
				const applyPreset = function () {
					const parts                                       = preset.value.split( 'x' );
					document.getElementById( 'ozdemag-width' ).value  = parts[0] || 0;
					document.getElementById( 'ozdemag-height' ).value = parts[1] || 0;
					document.getElementById( 'ozdemag-resize-mode' ).value = 'crop';
				};
				preset.addEventListener( 'change', applyPreset );
				applyPreset();
			}

			convertForm.addEventListener(
				'submit',
				function (event) {
					event.preventDefault();
					const scope       = convertForm.querySelector( '[name="source_type"]:checked' ).value;
					const selectedIds = idsInput.value.split( ',' ).filter( Boolean );
					if (scope === 'all' || (scope === 'media' && selectedIds.length > 30)) {
						if (window.ozdemagImageFileXLibrary) {
							window.ozdemagImageFileXLibrary.convert( convertForm );
						} else {
							showMessage( result, ozdemagImageFileX.failed );
						}
						return;
					}
					result.setAttribute( 'role', 'status' );
					result.setAttribute( 'aria-live', 'polite' );
					const data = new FormData( convertForm );
					if (scope === 'upload') {
						const files = convertForm.querySelector('input[type="file"]');
						const count = files ? files.files.length : 0;
						if (count > 30) {
							showMessage(result, ozdemagImageFileX.tooManyFiles);
							return;
						}
						data.append('selected_files_count', count);
					}
					data.append( 'action', 'ozdemag_imagefilex_convert' );
					data.append( 'nonce', ozdemagImageFileX.nonce );
					showMessage( result, ozdemagImageFileX.working );
					setBusy( convertForm, true );

					fetch( ozdemagImageFileX.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' } )
					.then(
						function (response) {
							return response.json(); }
					)
					.then(
						function (response) {
							if ( ! response.success) {
								throw new Error( response.data && response.data.message ? response.data.message : ozdemagImageFileX.failed );
							}
							result.replaceChildren();
							const heading       = document.createElement( 'p' );
							heading.textContent = response.data.message;
							result.appendChild( heading );
							const list = document.createElement( 'ul' );
							(response.data.items || []).forEach(
								function (item) {
									const li       = document.createElement( 'li' );
									li.textContent = item.success ? item.name + ' — ' + item.width + '×' + item.height : item.name + ' — ' + ozdemagImageFileX.errorLabel + ' ' + item.message;
									if (item.success && item.size_message) {
										li.appendChild( document.createTextNode( ' — ' + item.size_message ) );
									}
									if (item.edit_url) {
										const link       = document.createElement( 'a' );
										link.href        = item.edit_url;
										link.textContent = ' ' + ozdemagImageFileX.editMedia;
										li.appendChild( link );
									}
									if (item.download_url) {
										const download       = document.createElement( 'a' );
										download.href        = item.download_url;
										download.textContent = ' ' + ozdemagImageFileX.downloadFile;
										li.appendChild( download );
									}
									list.appendChild( li );
								}
							);
							result.appendChild( list );
							addLink( result, response.data.download_url, response.data.download_is_zip ? ozdemagImageFileX.downloadZip : ozdemagImageFileX.downloadFile );
							if ( response.data.download_notice ) {
								const notice       = document.createElement( 'p' );
								notice.textContent = response.data.download_notice;
								result.appendChild( notice );
							}
							if ( ozdemagImageFileX.library ) {
								const labels        = ozdemagImageFileX.library;
								const items         = response.data.items || [];
								const successes     = items.filter(
									function (item) {
										return item.success; }
								).length;
								const failures      = items.length - successes;
								heading.textContent = items.length === 1 ? ( failures ? labels.failedSingle : labels.completeSingle ) : ( failures ? labels.completeErrors : labels.complete );
								const counts        = document.createElement( 'p' );
								counts.className    = 'ozdemag-batch-counts';
								counts.textContent  = labels.success + ': ' + successes + '. ' + labels.error + ': ' + failures + '.';
								result.insertBefore( counts, heading );
								const back       = document.createElement( 'button' );
								back.type        = 'button';
								back.className   = 'button';
								back.textContent = labels.back;
								back.addEventListener(
									'click',
									function () {
										result.replaceChildren();
										convertForm.querySelector( 'button[type="submit"]' ).focus();
									}
								);
								result.appendChild( back );
							}
							result.focus();
						}
					)
					.catch(
						function (error) {
							showMessage( result, error.message ); }
					)
					.finally(
						function () {
							setBusy( convertForm, false ); }
					);
				}
			);
		}

		const textForm = document.getElementById( 'ozdemag-imagefilex-text-form' );
		if (textForm) {
			const result = document.getElementById( 'ozdemag-text-result' );
			textForm.addEventListener(
				'submit',
				function (event) {
					event.preventDefault();
					const data = new FormData( textForm );
					data.append( 'action', 'ozdemag_imagefilex_text_image' );
					data.append( 'nonce', ozdemagImageFileX.nonce );
					showMessage( result, ozdemagImageFileX.creating );
					setBusy( textForm, true );
					fetch( ozdemagImageFileX.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' } )
					.then(
						function (response) {
							return response.json(); }
					)
					.then(
						function (response) {
							if ( ! response.success) {
								throw new Error( response.data && response.data.message ? response.data.message : ozdemagImageFileX.textFailed );
							}
							showMessage( result, response.data.message );
							addLink( result, response.data.edit_url, ozdemagImageFileX.editMedia );
							addLink( result, response.data.download_url, ozdemagImageFileX.downloadFile );
						}
					)
					.catch(
						function (error) {
							showMessage( result, error.message ); }
					)
					.finally(
						function () {
							setBusy( textForm, false ); }
					);
				}
			);
		}
	}
	window.ozdemagImageFileXInit = init;
	init();
}());
