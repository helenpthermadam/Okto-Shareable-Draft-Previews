jQuery(function($) {
    // Pagination variables
    const perPage = 10;
    let currentPage = 1;
    let filteredRows = [];

    // Initialize pagination
    function initPagination() {
        const $allRows = $('.osdp-link-row');
        filteredRows = $allRows.toArray();
        renderPagination();
    }

    // Render pagination based on filtered results
    function renderPagination() {
        const totalItems = filteredRows.length;
        const totalPages = Math.ceil(totalItems / perPage);
        
        // Hide all rows first
        $('.osdp-link-row').hide();
        
        // Show current page rows
        const start = (currentPage - 1) * perPage;
        const end = start + perPage;
        $(filteredRows).slice(start, end).show();
        
        // Update result count
        const showing = Math.min(end, totalItems);
        $('#osdp-result-count').text(
            totalItems + ' item' + (totalItems !== 1 ? 's' : '')
        );
        
        // Generate pagination links
        let paginationHTML = '';
        
        if (totalPages > 1) {
            // Previous button
            if (currentPage > 1) {
                paginationHTML += '<a class="prev-page" data-page="' + (currentPage - 1) + '" href="#">Previous</a>';
            }
            
            // Page numbers
            for (let i = 1; i <= totalPages; i++) {
                if (i === currentPage) {
                    paginationHTML += '<span class="current">' + i + '</span>';
                } else if (
                    i === 1 || 
                    i === totalPages || 
                    (i >= currentPage - 2 && i <= currentPage + 2)
                ) {
                    paginationHTML += '<a class="page-num" data-page="' + i + '" href="#">' + i + '</a>';
                } else if (i === currentPage - 3 || i === currentPage + 3) {
                    paginationHTML += '<span class="page-dots">...</span>';
                }
            }
            
            // Next button
            if (currentPage < totalPages) {
                paginationHTML += '<a class="next-page" data-page="' + (currentPage + 1) + '" href="#">Next</a>';
            }
        }
        
        $('#osdp-pagination-links').html(paginationHTML);
        
        // Show/hide pagination and no results
        if (totalItems === 0) {
            $('#osdp-pagination-controls').hide();
            $('#osdp-no-results').show();
        } else {
            $('#osdp-pagination-controls').show();
            $('#osdp-no-results').hide();
        }
    }

    // Handle pagination clicks
    $(document).on('click', '.pagination-links a', function(e) {
        e.preventDefault();
        const page = parseInt($(this).data('page'));
        if (page && page !== currentPage) {
            currentPage = page;
            renderPagination();
            // Scroll to top of table
            $('html, body').animate({
                scrollTop: $('.osdp-links-table').offset().top - 50
            }, 300);
        }
    });

    // Live Search for Links Table
    $('#osdp-links-search').on('input', function() {
        const query = $(this).val().toLowerCase().trim();
        const $allRows = $('.osdp-link-row');
        
        if (query === '') {
            // No search - show all rows with pagination
            filteredRows = $allRows.toArray();
        } else {
            // Filter rows based on search
            filteredRows = $allRows.filter(function() {
                const searchData = $(this).data('search') || '';
                return searchData.includes(query);
            }).toArray();
        }
        
        // Reset to page 1 when searching
        currentPage = 1;
        renderPagination();
    });

    // Initialize on page load
    initPagination();

    // === TRUE INLINE QUICK EDIT (like WordPress core) ===
    $(document).on('click', '.osdp-quick-edit-trigger', function(e) {
        e.preventDefault();
        const $cell = $(this).closest('.osdp-title-cell');
        $cell.find('.osdp-title-display').hide();
        $cell.find('.osdp-inline-edit').show();
    });

    $(document).on('click', '.osdp-cancel-inline', function() {
        const $cell = $(this).closest('.osdp-title-cell');
        $cell.find('.osdp-inline-edit').hide();
        $cell.find('.osdp-title-display').show();
        $cell.find('.osdp-inline-status').empty();
    });

    $(document).on('click', '.osdp-save-inline', function() {
        const $button = $(this);
        const $cell = $button.closest('.osdp-title-cell');
        const linkId = $cell.data('link-id');
        const newTitle = $cell.find('.osdp-edit-title').val().trim();
        const newLabel = $cell.find('.osdp-edit-label').val().trim();
    
        $button.prop('disabled', true).text('Saving...');
    
        $.post(osdp_expiry_ajax.ajax_url, {
            action: 'osdp_quick_edit_save',
            nonce: osdp_expiry_ajax.nonce,
            link_id: linkId,
            post_title: newTitle || '(No title)',
            link_label: newLabel
        }, function(res) {
            if (res.success) {
                // Update title
                $cell.find('.osdp-post-title').text(res.data.post_title);
    
                // CORRECTED: Fix label insertion
                const $display = $cell.find('.osdp-title-display');
                const $label = $display.find('.osdp-link-label');
    
                if (res.data.link_label) {
                    const labelHtml = '<br><small class="osdp-link-label" style="color:#646970;">' + res.data.link_label + '</small>';
                    if ($label.length) {
                        $label.replaceWith(labelHtml);
                    } else {
                        $display.find('.osdp-post-title').after(labelHtml);
                    }
                } else {
                    $label.remove();
                }
                
                // Update search data attribute
                const $row = $cell.closest('tr');
                $row.attr('data-search', (res.data.post_title + ' ' + res.data.link_label).toLowerCase());
    
                // Switch back
                $cell.find('.osdp-inline-edit').hide();
                $cell.find('.osdp-title-display').show();
                $cell.find('.osdp-inline-status').text('Saved!').fadeOut(3000);
            } else {
                alert('Error saving changes');
            }
        }).always(function() {
            $button.prop('disabled', false).text('Save');
        });
    });

    // Copy button with feedback
    $(document).on('click', '.osdp-copy-btn', function() {
        const btn = $(this);
        const url = btn.data('full-url');
        const copyText = btn.find('.text-copy');
        const copiedText = btn.find('.text-copied');

        navigator.clipboard.writeText(url).then(() => {
            copyText.hide();
            copiedText.show();
            btn.css('background', '#46b450');

            setTimeout(() => {
                copiedText.hide();
                copyText.show();
                btn.css('background', '');
            }, 2000);
        }).catch(() => {
            alert('Failed to copy');
        });
    });

    // === METABOX-SPECIFIC HANDLERS (for post edit screen) ===
    // Toggle new link form in metabox
    $(document).on('click', '#osdp-new-link', function(e) {
        e.preventDefault();
        $('#osdp-new-link-form').slideToggle();
        $(this).text($('#osdp-new-link-form').is(':visible') ? 'Cancel' : ($('#osdp-links-list .osdp-link').length > 0 ? 'New Link' : 'Generate Link'));
    });

    // Cancel new link form in metabox
    $(document).on('click', '#osdp-cancel-link-btn', function(e) {
        e.preventDefault();
        $('#osdp-new-link-form').slideUp();
        $('#osdp-new-link').text($('#osdp-links-list .osdp-link').length > 0 ? 'New Link' : 'Generate Link');
    });

    // Show/hide custom datetime input for new link in metabox
    $(document).on('change', '#osdp-new-expiry', function() {
        if ($(this).val() === 'custom') {
            $('#osdp-new-custom-datetime-row').slideDown();
        } else {
            $('#osdp-new-custom-datetime-row').slideUp();
        }
    });

    // Create link with expiry in metabox
    $(document).on('click', '#osdp-create-link-btn', function(e) {
        e.preventDefault();

        const postId = $('#post_ID').val();
        const label = $('#osdp-new-label').val();
        const expirySetting = $('#osdp-new-expiry').val();
        const customDatetime = expirySetting === 'custom' ? $('#osdp-new-custom-datetime').val() : null;
        const button = $(this);
        const form = $('#osdp-new-link-form');

        button.prop('disabled', true).text('Creating...');

        $.post(osdp_ajax.ajax_url, {
            action: 'osdp_create_link',
            nonce: osdp_ajax.nonce,
            post_id: postId,
            label: label,
            expiry_setting: expirySetting,
            custom_datetime: customDatetime
        }, function(res) {
            if (res.success) {
                $('#osdp-links-list').prepend(res.data.html);
                form.slideUp();
                $('#osdp-new-link').text('New Link');
                // Reset form to default
                const defaultExpiry = $('#osdp-new-expiry option[selected]').val() || $('#osdp-new-expiry option:first').val();
                $('#osdp-new-expiry').val(defaultExpiry);
                $('#osdp-new-label').val('');
                $('#odp-new-custom-datetime').val('');
                $('#osdp-new-custom-datetime-row').hide();
            } else {
                alert('Error: ' + (res.data.message || 'Unknown'));
            }
        }).always(function() {
            button.prop('disabled', false).text('Create Link');
        });
    });

    // Copy to clipboard in metabox
    $(document).on('click', '.osdp-copy', function() {
        const input = $(this).prev();
        input.select();
        navigator.clipboard.writeText(input.val()).then(() => {
            const btn = $(this);
            const orig = btn.text();
            btn.text('Copied!');
            setTimeout(() => btn.text(orig), 2000);
        });
    });

    // Edit expiry - show edit form in metabox
    $(document).on('click', '.osdp-edit-expiry-link', function(e) {
        e.preventDefault();
        const link = $(this).closest('.osdp-link');
        link.find('.osdp-status-expiry-row, .osdp-expiry-date-row').hide();
        link.find('.osdp-expiry-edit').slideDown();
        $(this).closest('.osdp-actions').hide();
    });

    // Cancel expiry edit in metabox
    $(document).on('click', '.osdp-cancel-expiry', function(e) {
        e.preventDefault();
        const link = $(this).closest('.osdp-link');
        link.find('.osdp-expiry-edit').slideUp();
        link.find('.osdp-status-expiry-row, .osdp-expiry-date-row').show();
        link.find('.osdp-actions').show();
    });

    // Show/hide custom datetime input for edit expiry in metabox
    $(document).on('change', '.osdp-edit-expiry', function() {
        const customInput = $(this).closest('.osdp-expiry-edit').find('.osdp-edit-custom-datetime');
        if ($(this).val() === 'custom') {
            customInput.slideDown();
        } else {
            customInput.slideUp();
        }
    });

    // Save expiry in metabox
    $(document).on('click', '.osdp-save-expiry', function(e) {
        e.preventDefault();
        const link = $(this).closest('.osdp-link');
        const linkId = $(this).data('id');
        const expirySetting = link.find('.osdp-edit-expiry').val();
        const customDatetime = expirySetting === 'custom' ? link.find('.osdp-edit-custom-datetime').val() : null;
        const button = $(this);

        button.prop('disabled', true).text('Saving...');

        $.post(osdp_ajax.ajax_url, {
            action: 'osdp_update_expiry',
            nonce: osdp_ajax.nonce,
            link_id: linkId,
            expiry_setting: expirySetting,
            custom_datetime: customDatetime
        }, function(res) {
            if (res.success) {
                // Update expiry display text
                link.find('.osdp-expiry-display').text(res.data.expiry_display);
                
                // Update or create expiry date row
                const expiryDateRow = link.find('.osdp-expiry-date-row');
                if (res.data.expiry_date) {
                    if (expiryDateRow.length) {
                        expiryDateRow.find('.osdp-expiry-date').text(res.data.expiry_date);
                    } else {
                        // Create new expiry date row after status-expiry-row
                        const newDateRow = $('<div class="osdp-expiry-date-row"><small class="osdp-expiry-date">' + res.data.expiry_date + '</small></div>');
                        link.find('.osdp-status-expiry-row').after(newDateRow);
                    }
                } else {
                    expiryDateRow.remove();
                }
                
                // Hide edit form, show info
                link.find('.osdp-expiry-edit').slideUp();
                link.find('.osdp-status-expiry-row, .osdp-expiry-date-row').show();
                link.find('.osdp-actions').show();
            } else {
                alert('Error: ' + (res.data.message || 'Failed to update expiry'));
            }
        }).always(function() {
            button.prop('disabled', false).text('Save');
        });
    });

    // Revoke/Delete link in metabox
    $(document).on('click', '.osdp-revoke', function(e) {
        e.preventDefault();
        if (!confirm('Delete this link? This action cannot be undone.')) return;

        const link = $(this).closest('.osdp-link');
        const linkId = $(this).data('id');
        const button = $(this);
        button.prop('disabled', true);

        $.post(osdp_ajax.ajax_url, {
            action: 'osdp_revoke_link',
            nonce: osdp_ajax.nonce,
            link_id: linkId
        }).done(function(res) {
            if (res.success) {
                link.fadeOut(300, function() {
                    $(this).remove();
                    const remainingLinks = $('#osdp-links-list .osdp-link').length;
                    if (remainingLinks === 0) {
                        $('#osdp-new-link').text('Generate Link');
                    }
                });
            } else {
                alert('Error: ' + (res.data.message || 'Failed to delete link'));
                button.prop('disabled', false);
            }
        }).fail(function() {
            alert('Error: Failed to delete link');
            button.prop('disabled', false);
        });
    });

    // Show/hide custom datetime input for global settings
    $('#osdp_default_expiry').on('change', function() {
        if ($(this).val() === 'custom') {
            $('#osdp-custom-expiry-row').slideDown();
        } else {
            $('#osdp-custom-expiry-row').slideUp();
        }
    });

    // Show/hide custom datetime input for individual link expiry
    $(document).on('change', '.osdp-edit-expiry-select', function() {
        const customInput = $(this).closest('.osdp-expiry-edit-form').find('.osdp-edit-custom-datetime');
        if ($(this).val() === 'custom') {
            customInput.slideDown();
        } else {
            customInput.slideUp();
        }
    });

    // Edit expiry button - show edit form
    $(document).on('click', '.osdp-edit-expiry-btn', function(e) {
        e.preventDefault();
        const row = $(this).closest('tr');
        const cell = row.find('.osdp-expiry-cell');
        cell.find('.osdp-expiry-display').hide();
        cell.find('.osdp-expiry-edit-form').slideDown();
        $(this).hide();
    });

    // Cancel expiry edit
    $(document).on('click', '.osdp-cancel-expiry-btn', function(e) {
        e.preventDefault();
        const row = $(this).closest('tr');
        const cell = row.find('.osdp-expiry-cell');
        cell.find('.osdp-expiry-edit-form').slideUp();
        cell.find('.osdp-expiry-display').show();
        row.find('.osdp-edit-expiry-btn').show();
    });

    
    // Save expiry
    $(document).on('click', '.osdp-save-expiry-btn', function(e) {
        e.preventDefault();
        const row = $(this).closest('tr');
        const linkId = $(this).data('link-id');
        const form = row.find('.osdp-expiry-edit-form');
        const expirySetting = form.find('.osdp-edit-expiry-select').val();
        const customDatetime = expirySetting === 'custom' ? form.find('.osdp-edit-custom-datetime').val() : null;
        const button = $(this);

        button.prop('disabled', true).text('Saving...');

        $.post(osdp_expiry_ajax.ajax_url, {
            action: 'osdp_update_link_expiry',
            nonce: osdp_expiry_ajax.nonce,
            link_id: linkId,
            expiry_setting: expirySetting,
            custom_datetime: customDatetime
        }, function(res) {
            if (res.success) {
                // Update expiry display
                const displayDiv = row.find('.osdp-expiry-display');
                displayDiv.html('<strong>' + res.data.expiry_display + '</strong>');
                if (res.data.expiry_date) {
                    displayDiv.append('<br><small style="color: #646970;">' + res.data.expiry_date + '</small>');
                }
                // Reset button BEFORE hiding form
                button.prop('disabled', false).text('Save');
                // Hide edit form, show display
                form.slideUp();
                displayDiv.show();
                row.find('.osdp-edit-expiry-btn').show();
            } else {
                alert('Error: ' + (res.data.message || 'Failed to update expiry'));
                button.prop('disabled', false).text('Save');
            }
        }).fail(function() {
            alert('Error: Failed to update expiry');
            button.prop('disabled', false).text('Save');
        });
    });
});