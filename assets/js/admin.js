/**
 * Olama PDF Tools Admin JavaScript Application
 */

document.addEventListener( 'DOMContentLoaded', function() {
    // ── Application State ─────────────────────────────────────────────
    const state = {
        activeTab: 'split',
        uploadedFile: null, // { job_uuid, filename, filesize, page_count, is_encrypted }
        selectedMethod: 'every_page',
        uploadProgress: 0,
        pollingIntervalId: null,
        activeJobUuid: null,
        jobs: [],
        jobsTotal: 0,
        jobsLimit: 10,
        jobsOffset: 0,
        filters: {
            status: '',
            operation: '',
            search: ''
        }
    };
    window.olamaPdfGetUpload=()=>state.uploadedFile;

    // Shortcut variables from localized script data
    const apiBase = olamaPdfTools.apiUrl;
    const apiNonce = olamaPdfTools.nonce;
    const strings = olamaPdfTools.strings;

    // ── Initialization ────────────────────────────────────────────────
    initTabs();
    initUpload();
    initSplitMethods();
    initQueueSubmission();
    initJobsList();
    initDrawer();
    initSettingsAndDiagnostics();

    // ── Tab Navigation ────────────────────────────────────────────────
    function initTabs() {
        const tabs = document.querySelectorAll( '.olama-pdf-tabs .nav-tab' );
        const panels = document.querySelectorAll( '.olama-pdf-panel' );

        // Initial setup from localized config (url state tab parameters)
        if ( tabs.length ) {
            const selected = Array.from(tabs).find(tab => tab.id === 'tab-' + olamaPdfTools.defaultTab);
            switchTab((selected || tabs[0]).id.slice(4));
        }

        tabs.forEach( tab => {
            tab.addEventListener( 'click', function() {
                const tabId = this.id.replace( 'tab-', '' );
                switchTab( tabId );
            } );
        } );

        function switchTab( tabId ) {
            // Cancel polling if changing tabs, unless on processing screen
            if ( tabId !== 'split' && state.pollingIntervalId ) {
                stopPolling();
            }

            state.activeTab = tabId;
            
            // Toggle active classes
            tabs.forEach( t => {
                const id = t.id.replace( 'tab-', '' );
                if ( id === tabId ) {
                    t.classList.add( 'nav-tab-active' );
                    t.setAttribute( 'aria-selected', 'true' );
                } else {
                    t.classList.remove( 'nav-tab-active' );
                    t.setAttribute( 'aria-selected', 'false' );
                }
            } );

            panels.forEach( p => {
                const id = p.id.replace( 'panel-', '' );
                if ( id === tabId ) {
                    p.classList.add( 'panel-active' );
                } else {
                    p.classList.remove( 'panel-active' );
                }
            } );

            // Perform actions on tab load
            if ( tabId === 'jobs' ) {
                state.jobsOffset = 0;
                fetchJobsList();
            }
        }
    }

    // ── PDF Upload & Inspection ───────────────────────────────────────
    function initUpload() {
        const uploadZone = document.getElementById( 'pdf-upload-zone' );
        const fileInput = document.getElementById( 'pdf-file-input' );
        const btnRemove = document.getElementById( 'btn-remove-file' );
        const fileDetails = document.getElementById( 'pdf-file-details' );
        const optionsSection = document.getElementById( 'split-options-section' );
        const summaryCard = document.getElementById( 'split-summary-card' );

        if ( ! uploadZone || ! fileInput ) return;

        // Prevent event bubbling loop
        fileInput.addEventListener( 'click', ( e ) => e.stopPropagation() );

        // Trigger file input click safely without recursion
        uploadZone.addEventListener( 'click', ( e ) => {
            if ( e.target !== fileInput ) {
                fileInput.click();
            }
        } );
        uploadZone.addEventListener( 'keydown', ( e ) => {
            if ( e.key === 'Enter' || e.key === ' ' ) {
                e.preventDefault();
                fileInput.click();
            }
        } );

        // Drag events
        [ 'dragenter', 'dragover' ].forEach( eventName => {
            uploadZone.addEventListener( eventName, ( e ) => {
                e.preventDefault();
                uploadZone.classList.add( 'dragover' );
            }, false );
        } );

        [ 'dragleave', 'drop' ].forEach( eventName => {
            uploadZone.addEventListener( eventName, ( e ) => {
                e.preventDefault();
                uploadZone.classList.remove( 'dragover' );
            }, false );
        } );

        uploadZone.addEventListener( 'drop', ( e ) => {
            const dt = e.dataTransfer;
            const files = dt.files;
            if ( files.length ) {
                handleFileSelection( files[0] );
            }
        } );

        fileInput.addEventListener( 'change', function() {
            if ( this.files.length ) {
                handleFileSelection( this.files[0] );
            }
        } );

        btnRemove.addEventListener( 'click', discardUploadedFile );

        function discardUploadedFile() {
            const file = state.uploadedFile;
            if ( ! file ) {
                resetUploadUI();
                return;
            }

            fetch( `${apiBase}/jobs/${file.job_uuid}/files`, {
                method: 'DELETE',
                headers: { 'X-WP-Nonce': apiNonce }
            } ).finally( resetUploadUI );
        }

        function handleFileSelection( file ) {
            if ( file.type !== 'application/pdf' && ! file.name.endsWith( '.pdf' ) ) {
                alert( strings.invalid_file_type );
                return;
            }

            if ( file.size > olamaPdfTools.maxUploadSize ) {
                alert( strings.file_too_large );
                return;
            }

            uploadFile( file );
        }

        function uploadFile( file ) {
            const formData = new FormData();
            formData.append( 'file', file );

            // Switch to loading state
            const idleContent = document.getElementById( 'pdf-upload-idle-content' );
            const loadingContent = document.getElementById( 'pdf-upload-loading-content' );
            const progressEl = document.getElementById( 'pdf-upload-progress' );
            if ( idleContent ) idleContent.style.display = 'none';
            if ( loadingContent ) loadingContent.style.display = 'block';
            if ( progressEl ) progressEl.textContent = '0%';

            const xhr = new XMLHttpRequest();
            xhr.open( 'POST', `${apiBase}/upload`, true );
            xhr.setRequestHeader( 'X-WP-Nonce', apiNonce );

            xhr.upload.addEventListener( 'progress', ( e ) => {
                if ( e.lengthComputable ) {
                    const percent = Math.round( ( e.loaded / e.total ) * 100 );
                    if ( progressEl ) {
                        progressEl.textContent = percent + '%';
                    }
                }
            } );

            xhr.onload = function() {
                if ( xhr.status === 200 ) {
                    try {
                        const response = JSON.parse( xhr.responseText );
                        if ( response.success ) {
                            state.uploadedFile = response.data;
                            displayFileDetails();
                        } else {
                            alert( response.error_message || 'Upload failed' );
                            resetUploadUI();
                        }
                    } catch ( err ) {
                        alert( 'Invalid server response.' );
                        resetUploadUI();
                    }
                } else {
                    try {
                        const response = JSON.parse( xhr.responseText );
                        alert( response.error_message || 'Upload failed.' );
                    } catch ( err ) {
                        if ( xhr.status === 413 ) {
                            alert( 'The server rejected this upload because the request is too large.' );
                        } else if ( xhr.status === 500 && file.size > ( 25 * 1024 * 1024 ) ) {
                            alert( 'The web server rejected the large upload before WordPress could process it. Check the server request-size limit.' );
                        } else {
                            alert( 'Upload failed with HTTP status ' + xhr.status + '.' );
                        }
                    }
                    resetUploadUI();
                }
            };

            xhr.onerror = function() {
                alert( 'Network connection error during file upload.' );
                resetUploadUI();
            };

            xhr.send( formData );
        }

        function displayFileDetails() {
            const file = state.uploadedFile;
            
            // Hide upload zone, show details
            uploadZone.style.display = 'none';
            fileDetails.style.display = 'flex';
            optionsSection.style.display = 'block';
            summaryCard.style.display = 'block';

            document.getElementById( 'detail-filename' ).textContent = file.filename;
            document.getElementById( 'detail-filesize' ).textContent = formatBytes( file.filesize );

            const pagesEl = document.getElementById( 'detail-pages' );
            if ( file.is_encrypted ) {
                pagesEl.textContent = 'Encrypted PDF';
                pagesEl.className = 'encrypted-badge';
                document.getElementById( 'pdf-password-card' ).style.display = 'block';
            } else {
                pagesEl.textContent = file.page_count + ' ' + (file.page_count === 1 ? 'page' : 'pages');
                pagesEl.className = '';
                document.getElementById( 'pdf-password-card' ).style.display = 'none';
            }

            // Sync summary table
            document.getElementById( 'sum-filename' ).textContent = file.filename;
            document.getElementById( 'sum-pages' ).textContent = file.is_encrypted ? 'Encrypted' : file.page_count;

            updateSummaryAndPreview();
        }

        function resetUploadUI() {
            state.uploadedFile = null;
            
            // Reset inputs
            fileInput.value = '';
            const pwInput = document.getElementById( 'pdf-password-input' );
            if ( pwInput ) pwInput.value = '';
            const pgInput = document.getElementById( 'input-page-groups' );
            if ( pgInput ) pgInput.value = '';
            const epInput = document.getElementById( 'input-extract-pages' );
            if ( epInput ) epInput.value = '';
            const fsInput = document.getElementById( 'input-fixed-size' );
            if ( fsInput ) fsInput.value = '';

            // Restore upload zone to idle state (no innerHTML overwrite)
            const idleContent = document.getElementById( 'pdf-upload-idle-content' );
            const loadingContent = document.getElementById( 'pdf-upload-loading-content' );
            if ( idleContent ) idleContent.style.display = 'block';
            if ( loadingContent ) loadingContent.style.display = 'none';

            uploadZone.style.display = 'block';
            fileDetails.style.display = 'none';
            optionsSection.style.display = 'none';
            summaryCard.style.display = 'none';
            document.getElementById( 'pdf-password-card' ).style.display = 'none';
            document.getElementById( 'range-preview-box' ).style.display = 'none';

            // Stop polling if active
            stopPolling();
            document.getElementById( 'split-progress-panel' ).style.display = 'none';
            document.getElementById( 'split-layout-stage-upload' ).style.display = 'grid';
        }

        // Export reset function globally or connect to success restart
        document.getElementById( 'btn-success-start-another' ).addEventListener( 'click', resetUploadUI );
        document.getElementById( 'btn-progress-back' ).addEventListener( 'click', () => {
            document.getElementById( 'split-progress-panel' ).style.display = 'none';
            document.getElementById( 'split-layout-stage-upload' ).style.display = 'grid';
        } );
    }

    // ── Split Card Methods & Config Inputs ────────────────────────────
    function initSplitMethods() {
        const cards = document.querySelectorAll( '.split-methods-grid .method-card' );
        const pswInput = document.getElementById( 'pdf-password-input' );
        const btnTogglePsw = document.getElementById( 'btn-toggle-password' );

        if ( cards.length === 0 ) return;

        cards.forEach( card => {
            card.addEventListener( 'click', function() {
                cards.forEach( c => {
                    c.classList.remove( 'active-card' );
                    c.setAttribute( 'aria-checked', 'false' );
                } );
                this.classList.add( 'active-card' );
                this.setAttribute( 'aria-checked', 'true' );
                
                const method = this.getAttribute( 'data-method' );
                state.selectedMethod = method;

                // Toggle settings fields visibility
                document.querySelectorAll( '.config-form-block' ).forEach( block => {
                    block.style.display = 'none';
                } );
                
                const matchingBlock = document.getElementById( 'config-' + method );
                if ( matchingBlock ) {
                    matchingBlock.style.display = 'block';
                }

                updateSummaryAndPreview();
            } );
        } );

        // Password input eye toggle and live preview trigger
        if ( pswInput ) {
            pswInput.addEventListener( 'input', updateSummaryAndPreview );
            const pswForm = document.getElementById( 'pdf-password-form' );
            if ( pswForm ) {
                pswForm.addEventListener( 'submit', ( e ) => {
                    e.preventDefault();
                    updateSummaryAndPreview();
                } );
            }
        }

        if ( btnTogglePsw && pswInput ) {
            btnTogglePsw.addEventListener( 'click', () => {
                if ( pswInput.type === 'password' ) {
                    pswInput.type = 'text';
                    btnTogglePsw.textContent = 'Hide';
                } else {
                    pswInput.type = 'password';
                    btnTogglePsw.textContent = 'Show';
                }
            } );
        }

        // Input triggers for live preview
        const inputPageGroups = document.getElementById( 'input-page-groups' );
        if ( inputPageGroups ) {
            inputPageGroups.addEventListener( 'input', updateSummaryAndPreview );
        }
        
        const inputExtractPages = document.getElementById( 'input-extract-pages' );
        if ( inputExtractPages ) {
            inputExtractPages.addEventListener( 'input', updateSummaryAndPreview );
        }
        
        // Fixed size size controls
        document.querySelectorAll( '.fixed-presets .preset-btn' ).forEach( btn => {
            btn.addEventListener( 'click', function() {
                document.querySelectorAll( '.fixed-presets .preset-btn' ).forEach( b => b.classList.remove( 'active-preset' ) );
                this.classList.add( 'active-preset' );
                const inputFixedSize = document.getElementById( 'input-fixed-size' );
                if ( inputFixedSize ) {
                    inputFixedSize.value = this.getAttribute( 'data-size' );
                }
                updateSummaryAndPreview();
            } );
        } );

        const inputFixedSize = document.getElementById( 'input-fixed-size' );
        if ( inputFixedSize ) {
            inputFixedSize.addEventListener( 'input', function() {
                document.querySelectorAll( '.fixed-presets .preset-btn' ).forEach( b => b.classList.remove( 'active-preset' ) );
                updateSummaryAndPreview();
            } );
        }
    }

    // ── Page Interpretation Live Preview Generator ────────────────────
    function updateSummaryAndPreview() {
        const file = state.uploadedFile;
        if ( ! file ) return;

        const method = state.selectedMethod;
        const pageCount = file.is_encrypted ? 0 : file.page_count;

        let methodLabel = '';
        let expectedOutputs = '-';
        let previewHtml = '';
        let isValidRange = true;

        const previewBox = document.getElementById( 'range-preview-box' );
        const previewContent = document.getElementById( 'range-preview-content' );

        if ( method === 'every_page' ) {
            methodLabel = 'Split Every Page';
            expectedOutputs = file.is_encrypted ? '1 per page' : file.page_count + ' files';
            previewBox.style.display = 'none';
        } else if ( method === 'page_groups' ) {
            methodLabel = 'Split by Page Groups';
            const val = document.getElementById( 'input-page-groups' ).value.trim();

            if ( val === '' ) {
                previewBox.style.display = 'none';
                expectedOutputs = '-';
            } else {
                try {
                    const groups = parseRangeGroups( val, pageCount, file.is_encrypted );
                    expectedOutputs = groups.length + ' files';
                    
                    let html = '';
                    groups.forEach( ( group, idx ) => {
                        html += `<div>Output ${idx + 1}: Pages ${group.join( ', ' )}</div>`;
                    } );
                    previewHtml = html;
                    previewBox.style.display = 'block';
                } catch ( err ) {
                    previewHtml = `<span style="color:#dc2626;">Error: ${err.message}</span>`;
                    previewBox.style.display = 'block';
                    isValidRange = false;
                }
            }
        } else if ( method === 'extract_selected' ) {
            methodLabel = 'Extract Selected Pages';
            const val = document.getElementById( 'input-extract-pages' ).value.trim();

            if ( val === '' ) {
                previewBox.style.display = 'none';
                expectedOutputs = '-';
            } else {
                try {
                    const pages = parseSingleRange( val, pageCount, file.is_encrypted );
                    expectedOutputs = '1 file';
                    
                    previewHtml = `<div>One document containing pages: ${pages.join( ', ' )}</div>`;
                    previewBox.style.display = 'block';
                } catch ( err ) {
                    previewHtml = `<span style="color:#dc2626;">Error: ${err.message}</span>`;
                    previewBox.style.display = 'block';
                    isValidRange = false;
                }
            }
        } else if ( method === 'fixed_size' ) {
            methodLabel = 'Split into Fixed Groups';
            const sizeVal = parseInt( document.getElementById( 'input-fixed-size' ).value );

            if ( isNaN( sizeVal ) || sizeVal < 1 ) {
                previewBox.style.display = 'none';
                expectedOutputs = '-';
            } else {
                if ( file.is_encrypted ) {
                    expectedOutputs = `Groups of ${sizeVal} pages`;
                    previewBox.style.display = 'none';
                } else {
                    const numOutputs = Math.ceil( pageCount / sizeVal );
                    expectedOutputs = numOutputs + ' files';
                    
                    let html = '';
                    let groupIndex = 1;
                    for ( let i = 1; i <= pageCount; i += sizeVal ) {
                        let end = i + sizeVal - 1;
                        if ( end > pageCount ) {
                            end = pageCount;
                        }
                        if ( i === end ) {
                            html += `<div>Output ${groupIndex}: Page ${i}</div>`;
                        } else {
                            html += `<div>Output ${groupIndex}: Pages ${i}–${end}</div>`;
                        }
                        groupIndex++;
                    }
                    previewHtml = html;
                    previewBox.style.display = 'block';
                }
            }
        }

        // Update summaries in side panel
        document.getElementById( 'sum-method' ).textContent = methodLabel;
        document.getElementById( 'sum-outputs' ).textContent = expectedOutputs;
        if ( previewHtml ) {
            previewContent.innerHTML = previewHtml;
        }

        // Disable/enable submit based on range validations
        document.getElementById( 'btn-queue-job' ).disabled = ! isValidRange;
    }

    // ── Range Parsers (Matching PHP page logic) ──────────────────────
    function parseRangeGroups( input, maxPage, isEncrypted ) {
        const tokens = input.split( ',' );
        const groups = [];
        const seen = {};

        tokens.forEach( token => {
            const t = token.trim();
            if ( t === '' ) throw new Error( 'Empty group separator' );

            const group = [];
            if ( t.includes( '-' ) ) {
                const parts = t.split( '-' );
                if ( parts.length !== 2 ) throw new Error( 'Invalid range' );
                
                const start = parseInt( parts[0].trim() );
                const end = parseInt( parts[1].trim() );

                if ( isNaN( start ) || isNaN( end ) ) throw new Error( 'Numeric boundaries required' );
                if ( start < 1 || end < 1 ) throw new Error( 'Page bounds start at 1' );
                if ( start > end ) throw new Error( 'Start must be <= End page' );
                
                if ( ! isEncrypted && ( start > maxPage || end > maxPage ) ) {
                    throw new Error( `Boundaries exceed PDF page count of ${maxPage}` );
                }

                for ( let i = start; i <= end; i++ ) {
                    if ( seen[i] ) throw new Error( `Overlap page ${i} referenced multiple times` );
                    seen[i] = true;
                    group.push( i );
                }
            } else {
                const p = parseInt( t );
                if ( isNaN( p ) ) throw new Error( 'Page must be numeric' );
                if ( p < 1 ) throw new Error( 'Page starts at 1' );
                if ( ! isEncrypted && p > maxPage ) {
                    throw new Error( `Page ${p} exceeds total count ${maxPage}` );
                }

                if ( seen[p] ) throw new Error( `Overlap page ${p} referenced multiple times` );
                seen[p] = true;
                group.push( p );
            }
            groups.push( group );
        } );

        if ( groups.length > olamaPdfTools.maxOutputs ) {
            throw new Error( `Creates ${groups.length} files, exceeds max outputs limit of ${olamaPdfTools.maxOutputs}` );
        }

        return groups;
    }

    function parseSingleRange( input, maxPage, isEncrypted ) {
        const tokens = input.split( ',' );
        const pages = [];
        const seen = {};

        tokens.forEach( token => {
            const t = token.trim();
            if ( t === '' ) throw new Error( 'Empty token separator' );

            if ( t.includes( '-' ) ) {
                const parts = t.split( '-' );
                if ( parts.length !== 2 ) throw new Error( 'Invalid range' );
                
                const start = parseInt( parts[0].trim() );
                const end = parseInt( parts[1].trim() );

                if ( isNaN( start ) || isNaN( end ) ) throw new Error( 'Numeric boundaries required' );
                if ( start < 1 || end < 1 ) throw new Error( 'Page bounds start at 1' );
                if ( start > end ) throw new Error( 'Start must be <= End page' );
                
                if ( ! isEncrypted && ( start > maxPage || end > maxPage ) ) {
                    throw new Error( `Boundaries exceed PDF page count of ${maxPage}` );
                }

                for ( let i = start; i <= end; i++ ) {
                    if ( seen[i] ) throw new Error( `Duplicate page ${i} detected` );
                    seen[i] = true;
                    pages.push( i );
                }
            } else {
                const p = parseInt( t );
                if ( isNaN( p ) ) throw new Error( 'Page must be numeric' );
                if ( p < 1 ) throw new Error( 'Page starts at 1' );
                if ( ! isEncrypted && p > maxPage ) {
                    throw new Error( `Page ${p} exceeds total count ${maxPage}` );
                }

                if ( seen[p] ) throw new Error( `Duplicate page ${p} detected` );
                seen[p] = true;
                pages.push( p );
            }
        } );

        return pages;
    }

    // ── Queue Submissions & Heartbeat Polling ────────────────────────
    function initQueueSubmission() {
        const btnQueue = document.getElementById( 'btn-queue-job' );
        if ( ! btnQueue ) return;

        btnQueue.addEventListener( 'click', () => {
            const file = state.uploadedFile;
            if ( ! file ) return;

            const password = document.getElementById( 'pdf-password-input' ).value;
            const method = state.selectedMethod;
            
            // Build config payload
            const config = {};
            config.watermark = window.olamaWatermarks ? window.olamaWatermarks.get('pdf') : {choice:'none'};
            if ( method === 'page_groups' ) {
                config.range = document.getElementById( 'input-page-groups' ).value.trim();
                if ( ! config.range ) {
                    alert( 'Please configure the page group ranges.' );
                    return;
                }
            } else if ( method === 'extract_selected' ) {
                config.range = document.getElementById( 'input-extract-pages' ).value.trim();
                if ( ! config.range ) {
                    alert( 'Please configure the pages to extract.' );
                    return;
                }
            } else if ( method === 'fixed_size' ) {
                config.size = parseInt( document.getElementById( 'input-fixed-size' ).value );
                if ( isNaN( config.size ) || config.size < 1 ) {
                    alert( 'Please configure a valid group size.' );
                    return;
                }
            }

            // Submit queue AJAX
            btnQueue.disabled = true;
            
            fetch( `${apiBase}/jobs`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': apiNonce
                },
                body: JSON.stringify( {
                    job_uuid: file.job_uuid,
                    operation: method,
                    config: config,
                    password: password
                } )
            } )
            .then( response => response.json() )
            .then( res => {
                if ( res.success ) {
                    // Hide configuration, show progress panel
                    document.getElementById( 'split-layout-stage-upload' ).style.display = 'none';
                    
                    const progressPanel = document.getElementById( 'split-progress-panel' );
                    progressPanel.style.display = 'block';

                    state.activeJobUuid = file.job_uuid;
                    startPolling( file.job_uuid );
                } else {
                    alert( res.error_message || 'Queue request failed' );
                    btnQueue.disabled = false;
                }
            } )
            .catch( err => {
                alert( 'Network connection error during queue submit.' );
                btnQueue.disabled = false;
            } );
        } );
    }

    // ── Status Polling Loop ──────────────────────────────────────────
    function startPolling( jobUuid ) {
        stopPolling(); // Safely clear old loops

        // Reset step bars classes
        resetProgressSteps();

        // Run initial poll immediately
        pollJobStatus( jobUuid );

        // Schedule loop
        state.pollingIntervalId = setInterval( () => {
            pollJobStatus( jobUuid );
        }, 3000 ); // Poll every 3 seconds
    }

    function stopPolling() {
        if ( state.pollingIntervalId ) {
            clearInterval( state.pollingIntervalId );
            state.pollingIntervalId = null;
        }
    }

    function resetProgressSteps() {
        document.querySelectorAll( '.progress-timeline .timeline-step' ).forEach( el => {
            el.className = 'timeline-step';
        } );
        document.getElementById( 'progress-error-box' ).style.display = 'none';
        document.getElementById( 'progress-success-box' ).style.display = 'none';
        document.querySelector( '.progress-bar-container' ).style.display = 'block';
        document.getElementById( 'progress-badge' ).className = 'job-badge badge-processing';
        document.getElementById( 'progress-badge' ).textContent = 'Queued';
    }

    function pollJobStatus( jobUuid ) {
        fetch( `${apiBase}/jobs/${jobUuid}`, {
            headers: { 'X-WP-Nonce': apiNonce }
        } )
        .then( response => response.json() )
        .then( res => {
            if ( ! res.success ) {
                stopPolling();
                showJobProgressError( res.error_message || 'Error checking job status.' );
                return;
            }

            const job = res.data;
            updateProgressTimeline( job );

            if ( job.status === 'completed' ) {
                stopPolling();
                showJobProgressSuccess( job );
            } else if ( [ 'failed', 'cancelled', 'stalled' ].includes( job.status ) ) {
                stopPolling();
                showJobProgressError( job.error_message || 'Processing was aborted.' );
            }
        } )
        .catch( err => {
            // Do not stop polling on a temporary network fail, just log it.
        } );
    }

    function updateProgressTimeline( job ) {
        const badge = document.getElementById( 'progress-badge' );
        const msg = document.getElementById( 'progress-message' );

        msg.textContent = job.progress_message || 'Executing worker tasks...';
        badge.textContent = job.status.toUpperCase();

        const stepQueued = document.getElementById( 'step-queued' );
        const stepProcessing = document.getElementById( 'step-processing' );
        const stepPackaging = document.getElementById( 'step-packaging' );
        const stepCompleted = document.getElementById( 'step-completed' );

        // State classes assignment
        if ( job.status === 'queued' || job.status === 'validating' ) {
            stepQueued.className = 'timeline-step active-step';
            badge.className = 'job-badge badge-queued';
        } else if ( job.status === 'processing' ) {
            stepQueued.className = 'timeline-step completed-step';
            stepProcessing.className = 'timeline-step active-step';
            badge.className = 'job-badge badge-processing';
        } else if ( job.status === 'packaging' ) {
            stepQueued.className = 'timeline-step completed-step';
            stepProcessing.className = 'timeline-step completed-step';
            stepPackaging.className = 'timeline-step active-step';
            badge.className = 'job-badge badge-packaging';
        } else if ( job.status === 'completed' ) {
            stepQueued.className = 'timeline-step completed-step';
            stepProcessing.className = 'timeline-step completed-step';
            stepPackaging.className = 'timeline-step completed-step';
            stepCompleted.className = 'timeline-step completed-step';
            badge.className = 'job-badge badge-completed';
        }
    }

    function showJobProgressError( errorMsg ) {
        document.querySelector( '.progress-bar-container' ).style.display = 'none';
        document.getElementById( 'progress-badge' ).className = 'job-badge badge-failed';
        document.getElementById( 'progress-badge' ).textContent = 'FAILED';

        const errorBox = document.getElementById( 'progress-error-box' );
        document.getElementById( 'progress-error-msg' ).textContent = errorMsg;
        errorBox.style.display = 'block';

        // Connect retry button actions
        document.getElementById( 'btn-progress-retry' ).onclick = function() {
            if ( confirm( strings.are_you_sure ) ) {
                let retryPassword = null;
                if ( state.uploadedFile && state.uploadedFile.is_encrypted ) {
                    retryPassword = prompt( 'Enter the PDF password to retry this encrypted job:' );
                    if ( retryPassword === null || retryPassword === '' ) return;
                }
                fetch( `${apiBase}/jobs/${state.activeJobUuid}/retry`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': apiNonce
                    },
                    body: JSON.stringify( { password: retryPassword } )
                } )
                .then( response => response.json() )
                .then( res => {
                    if ( res.success ) {
                        startPolling( state.activeJobUuid );
                    } else {
                        alert( res.error_message || 'Retry failed' );
                    }
                } );
            }
        };
    }

    function showJobProgressSuccess( job ) {
        document.querySelector( '.progress-bar-container' ).style.display = 'none';
        
        const successBox = document.getElementById( 'progress-success-box' );
        document.getElementById( 'success-metric-count' ).textContent = job.output_count;
        document.getElementById( 'success-metric-size' ).textContent = job.output_size;
        
        if ( job.expires_at ) {
            const expiryDate = new Date( job.expires_at.replace( ' ', 'T' ) + 'Z' );
            document.getElementById( 'success-metric-expiry' ).textContent = expiryDate.toLocaleTimeString();
        } else {
            document.getElementById( 'success-metric-expiry' ).textContent = 'Never';
        }

        // ZIP download link
        const zipBtn = document.getElementById( 'btn-success-download-zip' );
        zipBtn.href = job.download_zip_url;

        // Individual outputs populator
        const listContainer = document.getElementById( 'success-individual-outputs' );
        listContainer.innerHTML = '';

        if ( job.outputs && job.outputs.length ) {
            job.outputs.forEach( file => {
                const row = document.createElement( 'div' );
                row.className = 'output-file-row';
                row.innerHTML = `
                    <span class="output-file-name">${file.filename}</span>
                    <div class="output-file-action-group">
                        <span class="output-file-size">${file.filesize}</span>
                        <a href="${file.download_url}" class="button button-secondary button-small"><span class="dashicons dashicons-download"></span> Download</a>
                    </div>
                `;
                listContainer.appendChild( row );
            } );
        } else {
            listContainer.innerHTML = `<p style="padding:16px;color:#64748b;margin:0;">No individual files found</p>`;
        }

        successBox.style.display = 'block';
    }

    // ── Recent Jobs Tab Datatable ─────────────────────────────────────
    function initJobsList() {
        const searchInput = document.getElementById( 'jobs-search-input' );
        const filterStatus = document.getElementById( 'jobs-filter-status' );
        const filterOperation = document.getElementById( 'jobs-filter-operation' );
        const btnPrev = document.getElementById( 'btn-pagination-prev' );
        const btnNext = document.getElementById( 'btn-pagination-next' );

        if ( ! searchInput ) return;

        // Filter event listeners
        let typingTimer;
        searchInput.addEventListener( 'input', () => {
            clearTimeout( typingTimer );
            typingTimer = setTimeout( () => {
                state.filters.search = searchInput.value;
                state.jobsOffset = 0;
                fetchJobsList();
            }, 400 );
        } );

        filterStatus.addEventListener( 'change', () => {
            state.filters.status = filterStatus.value;
            state.jobsOffset = 0;
            fetchJobsList();
        } );

        filterOperation.addEventListener( 'change', () => {
            state.filters.operation = filterOperation.value;
            state.jobsOffset = 0;
            fetchJobsList();
        } );

        btnPrev.addEventListener( 'click', () => {
            if ( state.jobsOffset > 0 ) {
                state.jobsOffset -= state.jobsLimit;
                fetchJobsList();
            }
        } );

        btnNext.addEventListener( 'click', () => {
            if ( state.jobsOffset + state.jobsLimit < state.jobsTotal ) {
                state.jobsOffset += state.jobsLimit;
                fetchJobsList();
            }
        } );
    }

    function fetchJobsList() {
        const tbody = document.getElementById( 'jobs-table-body' );
        tbody.innerHTML = `
            <tr class="loading-row">
                <td colspan="${olamaPdfTools.isAdmin ? 9 : 8}">
                    <div class="skeleton-row"></div>
                </td>
            </tr>
        `;

        const queryParams = new URLSearchParams( {
            limit: state.jobsLimit.toString(),
            offset: state.jobsOffset.toString(),
            search: state.filters.search,
            status: state.filters.status,
            operation: state.filters.operation
        } );

        fetch( `${apiBase}/jobs?${queryParams}`, {
            headers: { 'X-WP-Nonce': apiNonce }
        } )
        .then( response => response.json() )
        .then( res => {
            if ( ! res.success ) {
                tbody.innerHTML = `<tr><td colspan="${olamaPdfTools.isAdmin ? 9 : 8}" style="text-align:center;padding:24px;color:#dc2626;">Error loading jobs.</td></tr>`;
                return;
            }

            state.jobs = res.jobs;
            state.jobsTotal = res.total;

            renderJobsTable();
            renderPagination();
        } )
        .catch( err => {
            tbody.innerHTML = `<tr><td colspan="${olamaPdfTools.isAdmin ? 9 : 8}" style="text-align:center;padding:24px;color:#dc2626;">Connection error.</td></tr>`;
        } );
    }

    function renderJobsTable() {
        const tbody = document.getElementById( 'jobs-table-body' );
        tbody.innerHTML = '';

        if ( state.jobs.length === 0 ) {
            tbody.innerHTML = `<tr><td colspan="${olamaPdfTools.isAdmin ? 9 : 8}" style="text-align:center;padding:32px;color:#64748b;">No recent PDF splitting jobs found.</td></tr>`;
            return;
        }

        state.jobs.forEach( job => {
            const row = document.createElement( 'tr' );
            
            // Format dates
            const dateStr = new Date( job.created_at.replace( ' ', 'T' ) + 'Z' ).toLocaleDateString();
            
            // Format split operations labels
            const operationLabels = {
                every_page: 'Split Every Page',
                page_groups: 'Page Groups',
                extract_selected: 'Extract Pages',
                fixed_size: 'Fixed size chunks'
            };
            const opLabel = operationLabels[job.operation] || job.operation;

            // Retentions text
            let retentionText = '-';
            if ( job.status === 'completed' && job.expires_at ) {
                const diffSec = job.expires_in;
                if ( diffSec <= 0 ) {
                    retentionText = 'Expired';
                } else {
                    const min = Math.ceil( diffSec / 60 );
                    retentionText = min + ' min left';
                }
            } else if ( job.status === 'expired' || job.status === 'deleted' ) {
                retentionText = 'Cleaned Up';
            }

            let actionsHtml = `<button type="button" class="button button-secondary btn-view-job-details" data-uuid="${job.job_uuid}">Details</button>`;
            
            if ( job.status === 'completed' && job.download_zip_url ) {
                actionsHtml += `<a href="${job.download_zip_url}" class="button button-primary"><span class="dashicons dashicons-download" style="margin-top:2px;"></span> ZIP</a>`;
            }

            let adminCell = '';
            if ( olamaPdfTools.isAdmin ) {
                adminCell = `<td>${escHtml( job.owner_name )}</td>`;
            }

            row.innerHTML = `
                <td>${dateStr}</td>
                <td><strong>${escHtml( job.source_filename )}</strong></td>
                <td>${job.page_count}</td>
                <td>${opLabel}</td>
                <td>
                    <span class="job-badge badge-${job.status}">${job.status}</span>
                    ${job.stage && job.stage !== 'none' && job.status !== 'completed' ? `<span class="stage-text">${job.stage}</span>` : ''}
                </td>
                <td>${job.output_count ? `${job.output_count} files (${job.output_size})` : '-'}</td>
                ${adminCell}
                <td>${retentionText}</td>
                <td>
                    <div class="row-actions-group">
                        ${actionsHtml}
                    </div>
                </td>
            `;

            tbody.appendChild( row );
        } );

        // Attach listener for Details drawer click
        tbody.querySelectorAll( '.btn-view-job-details' ).forEach( btn => {
            btn.addEventListener( 'click', function() {
                const uuid = this.getAttribute( 'data-uuid' );
                openJobDetailsDrawer( uuid );
            } );
        } );
    }

    function renderPagination() {
        const footer = document.getElementById( 'jobs-pagination-footer' );
        const info = document.getElementById( 'jobs-pagination-info' );
        const btnPrev = document.getElementById( 'btn-pagination-prev' );
        const btnNext = document.getElementById( 'btn-pagination-next' );

        if ( state.jobsTotal === 0 ) {
            footer.style.display = 'none';
            return;
        }

        footer.style.display = 'flex';
        const start = state.jobsOffset + 1;
        const end = Math.min( state.jobsOffset + state.jobsLimit, state.jobsTotal );
        info.textContent = `Showing ${start}-${end} of ${state.jobsTotal} jobs`;

        btnPrev.disabled = state.jobsOffset === 0;
        btnNext.disabled = state.jobsOffset + state.jobsLimit >= state.jobsTotal;
    }

    // ── Job Details Drawer Controller ─────────────────────────────────
    function initDrawer() {
        const overlay = document.getElementById( 'job-details-drawer-overlay' );
        const drawer = document.getElementById( 'job-details-drawer' );
        const btnClose = document.getElementById( 'btn-close-drawer' );

        if ( ! btnClose ) return;

        // Close drawer events
        const close = () => {
            overlay.style.display = 'none';
            drawer.style.display = 'none';
            document.body.style.overflow = ''; // Restore scroll
        };

        btnClose.addEventListener( 'click', close );
        overlay.addEventListener( 'click', close );
        
        // Listen to Escape key to close
        document.addEventListener( 'keydown', ( e ) => {
            if ( e.key === 'Escape' && drawer.style.display === 'block' ) {
                close();
            }
        } );
    }

    function openJobDetailsDrawer( jobUuid ) {
        const overlay = document.getElementById( 'job-details-drawer-overlay' );
        const drawer = document.getElementById( 'job-details-drawer' );
        const loading = document.getElementById( 'drawer-content-loading' );
        const body = document.getElementById( 'drawer-content-body' );

        overlay.style.display = 'block';
        drawer.style.display = 'block';
        loading.style.display = 'block';
        body.style.display = 'none';
        document.body.style.overflow = 'hidden'; // Block background scroll

        fetch( `${apiBase}/jobs/${jobUuid}`, {
            headers: { 'X-WP-Nonce': apiNonce }
        } )
        .then( response => response.json() )
        .then( res => {
            if ( ! res.success ) {
                alert( res.error_message || 'Failed to fetch job details.' );
                overlay.style.display = 'none';
                drawer.style.display = 'none';
                document.body.style.overflow = '';
                return;
            }

            const job = res.data;
            populateDrawerDetails( job );

            loading.style.display = 'none';
            body.style.display = 'block';
        } )
        .catch( err => {
            alert( 'Error fetching details.' );
            overlay.style.display = 'none';
            drawer.style.display = 'none';
            document.body.style.overflow = '';
        } );
    }

    function populateDrawerDetails( job ) {
        document.getElementById( 'drawer-meta-uuid' ).textContent = job.job_uuid;
        document.getElementById( 'drawer-meta-filename' ).textContent = job.source_filename;
        document.getElementById( 'drawer-meta-size' ).textContent = job.source_size;
        document.getElementById( 'drawer-meta-pages' ).textContent = job.page_count;
        document.getElementById( 'drawer-meta-encryption' ).textContent = job.is_encrypted ? 'Encrypted (Yes)' : 'No';
        document.getElementById( 'drawer-meta-attempts' ).textContent = job.attempt_count + ' / ' + job.max_attempts;
        document.getElementById( 'drawer-meta-duration' ).textContent = job.processing_duration ? job.processing_duration + 's' : '-';
        document.getElementById( 'drawer-meta-wait' ).textContent = job.queue_wait_duration ? job.queue_wait_duration + 's' : '-';

        // Operations label
        const operationLabels = {
            every_page: 'Split Every Page',
            page_groups: 'Page Groups',
            extract_selected: 'Extract Pages',
            fixed_size: 'Fixed size chunks'
        };
        document.getElementById( 'drawer-meta-operation' ).textContent = operationLabels[job.operation] || job.operation;

        // Config layout
        const rangeRow = document.getElementById( 'row-drawer-meta-range' );
        if ( job.operation === 'every_page' ) {
            rangeRow.style.display = 'none';
        } else {
            rangeRow.style.display = 'table-row';
            const rangeText = job.operation === 'fixed_size' ? `Split every ${job.operationConfig?.size || 1} pages` : (job.operationConfig?.range || '-');
            document.getElementById( 'drawer-meta-range' ).textContent = rangeText;
        }

        // Timeline populate
        const timeline = document.getElementById( 'drawer-job-timeline' );
        timeline.innerHTML = '';
        
        const steps = [
            { id: 'queued', label: 'Job Queued' },
            { id: 'processing', label: 'Processing PDF' },
            { id: 'packaging', label: 'Packaging ZIP' },
            { id: 'completed', label: 'Completed' }
        ];

        steps.forEach( step => {
            const stepEl = document.createElement( 'div' );
            stepEl.className = 'drawer-timeline-step';

            // Mark completion states
            if ( job.status === 'completed' ) {
                stepEl.classList.add( 'completed-step' );
            } else if ( job.status === 'failed' || job.status === 'stalled' ) {
                if ( step.id === 'completed' ) {
                    stepEl.style.display = 'none'; // Don't show completed if failed
                } else {
                    stepEl.classList.add( 'completed-step' );
                }
            } else {
                // Active mapping
                if ( step.id === 'queued' && ( job.status === 'queued' || job.status === 'validating' ) ) {
                    stepEl.classList.add( 'active-step' );
                } else if ( step.id === 'processing' && job.status === 'processing' ) {
                    stepEl.classList.add( 'active-step' );
                    stepEl.previousElementSibling.classList.add( 'completed-step' );
                } else if ( step.id === 'packaging' && job.status === 'packaging' ) {
                    stepEl.classList.add( 'active-step' );
                    stepEl.previousElementSibling.classList.add( 'completed-step' );
                }
            }

            stepEl.innerHTML = `
                <strong>${step.label}</strong>
                <span>${step.id === job.status || (step.id === 'queued' && job.status === 'validating') ? job.progress_message : ''}</span>
            `;
            timeline.appendChild( stepEl );
        } );

        // Handle error displays
        const errorSection = document.getElementById( 'drawer-section-error' );
        if ( [ 'failed', 'stalled' ].includes( job.status ) ) {
            document.getElementById( 'drawer-error-code' ).textContent = job.error_code || 'error';
            document.getElementById( 'drawer-error-message' ).textContent = job.error_message || 'An unknown execution error occurred.';
            errorSection.style.display = 'block';
        } else {
            errorSection.style.display = 'none';
        }

        // Outputs display
        const outputsSection = document.getElementById( 'drawer-section-outputs' );
        const outputsBody = document.getElementById( 'drawer-outputs-body' );
        const downloadZipBtn = document.getElementById( 'drawer-btn-download-zip' );

        if ( job.status === 'completed' && job.outputs && job.outputs.length ) {
            downloadZipBtn.href = job.download_zip_url;
            outputsBody.innerHTML = '';
            
            job.outputs.forEach( file => {
                const tr = document.createElement( 'tr' );
                tr.innerHTML = `
                    <td><strong>${file.filename}</strong></td>
                    <td>${file.filesize}</td>
                    <td><a href="${file.download_url}" class="button button-secondary button-small"><span class="dashicons dashicons-download"></span></a></td>
                `;
                outputsBody.appendChild( tr );
            } );
            
            outputsSection.style.display = 'block';
        } else {
            outputsSection.style.display = 'none';
        }

        // Footer action buttons setup
        const btnRetry = document.getElementById( 'drawer-btn-retry' );
        const btnCancel = document.getElementById( 'drawer-btn-cancel' );
        const btnDelete = document.getElementById( 'drawer-btn-delete' );

        // Defaults
        btnRetry.style.display = 'none';
        btnCancel.style.display = 'none';
        btnDelete.style.display = 'none';

        if ( [ 'failed', 'stalled' ].includes( job.status ) && job.attempt_count < job.max_attempts ) {
            btnRetry.style.display = 'block';
            btnRetry.onclick = function() {
                if ( confirm( strings.retry_confirm ) ) {
                    let retryPassword = null;
                    if ( job.is_encrypted ) {
                        retryPassword = prompt( 'Enter the PDF password to retry this encrypted job:' );
                        if ( retryPassword === null || retryPassword === '' ) return;
                    }
                    fetch( `${apiBase}/jobs/${job.job_uuid}/retry`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': apiNonce
                        },
                        body: JSON.stringify( { password: retryPassword } )
                    } )
                    .then( response => response.json() )
                    .then( res => {
                        if ( res.success ) {
                            openJobDetailsDrawer( job.job_uuid );
                            fetchJobsList();
                        } else {
                            alert( res.error_message || 'Retry failed' );
                        }
                    } );
                }
            };
        }

        if ( job.status === 'queued' ) {
            btnCancel.style.display = 'block';
            btnCancel.onclick = function() {
                if ( confirm( strings.cancel_confirm ) ) {
                    fetch( `${apiBase}/jobs/${job.job_uuid}/cancel`, {
                        method: 'POST',
                        headers: { 'X-WP-Nonce': apiNonce }
                    } )
                    .then( response => response.json() )
                    .then( res => {
                        if ( res.success ) {
                            openJobDetailsDrawer( job.job_uuid );
                            fetchJobsList();
                        } else {
                            alert( res.error_message || 'Cancellation failed' );
                        }
                    } );
                }
            };
        }

        // Show delete option if job has files (not expired/deleted)
        if ( [ 'completed', 'failed', 'stalled', 'cancelled' ].includes( job.status ) ) {
            btnDelete.style.display = 'block';
            btnDelete.onclick = function() {
                if ( confirm( strings.delete_confirm ) ) {
                    fetch( `${apiBase}/jobs/${job.job_uuid}/files`, {
                        method: 'DELETE',
                        headers: { 'X-WP-Nonce': apiNonce }
                    } )
                    .then( response => response.json() )
                    .then( res => {
                        if ( res.success ) {
                            openJobDetailsDrawer( job.job_uuid );
                            fetchJobsList();
                        } else {
                            alert( res.error_message || 'Delete failed' );
                        }
                    } );
                }
            };
        }
    }

    // ── Settings Updates & Self-Test Suite Runner ────────────────────
    function initSettingsAndDiagnostics() {
        const btnSave = document.getElementById( 'btn-save-settings' );
        const btnTest = document.getElementById( 'btn-run-self-test' );

        if ( ! btnSave ) return;

        // Save Settings
        btnSave.addEventListener( 'click', () => {
            const formData = new FormData( document.getElementById( 'pdf-settings-form' ) );
            const data = {};
            formData.forEach( ( value, key ) => {
                // Handle checkbox fields
                data[key] = value;
            } );

            // Checkboxes that are unchecked won't appear in FormData
            const checks = [ 'delete_immediately_after_zip', 'remove_data_on_uninstall', 'enable_split_books', 'book_organize_by_unit', 'book_allow_overlap', 'book_allow_duplicates', 'book_require_all_lessons', 'book_allow_custom_rows', 'book_generate_csv', 'book_generate_json', 'watermark_enabled', 'watermark_allow_none', 'watermark_allow_custom', 'watermark_manifest_text' ];
            checks.forEach( key => {
                const el = document.getElementById( 'setting-' + key ) || document.querySelector(`[name="${key}"]`);
                if ( el ) {
                    data[key] = el.checked ? 1 : 0;
                }
            } );

            btnSave.disabled = true;

            fetch( `${apiBase}/settings`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': apiNonce
                },
                body: JSON.stringify( data )
            } )
            .then( response => response.json() )
            .then( res => {
                btnSave.disabled = false;
                if ( res.success ) {
                    const successMsg = document.getElementById( 'settings-save-success-msg' );
                    successMsg.style.display = 'inline-block';
                    setTimeout( () => {
                        successMsg.style.display = 'none';
                        window.location.reload(); // Reload to refresh diagnostics capabilities list
                    }, 1500 );
                } else {
                    alert( res.error_message || 'Failed to save settings.' );
                }
            } )
            .catch( err => {
                btnSave.disabled = false;
                alert( 'Network connection error.' );
            } );
        } );

        // Run self test diagnostics
        btnTest.addEventListener( 'click', () => {
            btnTest.disabled = true;
            const resultsBox = document.getElementById( 'self-test-results' );
            const checklistUl = document.getElementById( 'self-test-checklist-ul' );

            resultsBox.style.display = 'block';
            checklistUl.innerHTML = `
                <li class="self-test-step test-running">
                    <span class="test-indicator"></span>
                    <span>${strings.self_test_running}</span>
                </li>
            `;

            // Hide overall status badges
            const badges = document.querySelectorAll( '.self-test-overall-badge' );
            badges.forEach( b => b.style.display = 'none' );

            fetch( `${apiBase}/diagnostics/self-test`, {
                method: 'POST',
                headers: { 'X-WP-Nonce': apiNonce }
            } )
            .then( response => {
                if ( ! response.ok ) {
                    return response.text().then( text => {
                        const cleanText = text ? text.replace( /<[^>]*>?/gm, ' ' ).trim().slice( 0, 150 ) : response.statusText;
                        throw new Error( `HTTP ${response.status} - ${cleanText || 'Server error'}` );
                    } );
                }
                return response.json();
            } )
            .then( res => {
                btnTest.disabled = false;
                checklistUl.innerHTML = '';
                
                if ( ! res.success || ! res.report ) {
                    const msg = ( res && res.message ) ? res.message : 'Self test failed to execute.';
                    checklistUl.innerHTML = `<li class="self-test-step test-failed"><span class="dashicons dashicons-dismiss test-indicator"></span> <span>${msg}</span></li>`;
                    return;
                }

                const report = res.report;
                
                // Labels mapping
                const stepLabels = {
                    temp_directory_writable: 'Temporary Folder Permissions',
                    qpdf_binary_detected: 'QPDF Binary Path Validation',
                    qpdf_version_report: 'QPDF Version Identity Check',
                    pdf_page_count_check: 'QPDF Page-Count Inspection',
                    pdf_page_extraction_check: 'QPDF Page Extraction',
                    zip_archive_compilation: 'ZIP Archiving and Verification',
                    database_operations: 'Database Tables Read/Write Validation',
                    queue_scheduler_check: 'Action Scheduler Queue Service Availability'
                };

                // Render checklist
                Object.keys( stepLabels ).forEach( key => {
                    const step = report[key];
                    if ( ! step ) return;

                    const li = document.createElement( 'li' );
                    li.className = 'self-test-step ' + ( step.status === 'pass' ? 'test-passed' : 'test-failed' );
                    
                    const icon = step.status === 'pass' ? 'dashicons-yes' : 'dashicons-dismiss';
                    li.innerHTML = `
                        <span class="dashicons ${icon} test-indicator"></span>
                        <span><strong>${stepLabels[key]}:</strong> ${step.message}</span>
                    `;
                    checklistUl.appendChild( li );
                } );

                // Show badges
                if ( report.overall_status === 'pass' ) {
                    document.getElementById( 'self-test-overall-badge' ).style.display = 'block';
                } else {
                    document.getElementById( 'self-test-overall-badge-failed' ).style.display = 'block';
                }
            } )
            .catch( err => {
                btnTest.disabled = false;
                const errMsg = ( err && err.message ) ? err.message : 'Connection error running tests.';
                checklistUl.innerHTML = `<li class="self-test-step test-failed"><span class="dashicons dashicons-dismiss test-indicator"></span> <span>${errMsg}</span></li>`;
            } );
        } );
    }

    // ── Helper Utilities ──────────────────────────────────────────────
    function formatBytes( bytes, decimals = 2 ) {
        if ( bytes === 0 ) return '0 B';
        const k = 1024;
        const dm = decimals < 0 ? 0 : decimals;
        const sizes = [ 'B', 'KB', 'MB', 'GB' ];
        const i = Math.floor( Math.log( bytes ) / Math.log( k ) );
        return parseFloat( ( bytes / Math.pow( k, i ) ).toFixed( dm ) ) + ' ' + sizes[i];
    }

    function escHtml( string ) {
        if ( ! string ) return '';
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return string.replace( /[&<>"']/g, function( m ) { return map[m]; } );
    }
} );
