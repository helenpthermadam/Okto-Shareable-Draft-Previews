jQuery(function($) {
    // Function to check and update expired links
    function checkExpiredLinks() {
        const now = Math.floor(Date.now() / 1000); // Current timestamp in seconds
        
        $('#osdp-links-list .osdp-link:not(.osdp-link-expired)').each(function() {
            const link = $(this);
            const expiryTimestamp = parseInt(link.attr('data-expires-at'));
            
            // Only check if we have a valid expiry timestamp
            if (expiryTimestamp && !isNaN(expiryTimestamp)) {
                if (expiryTimestamp <= now) {
                    // Mark link as expired
                    markLinkAsExpired(link);
                }
            }
        });
    }
    
    // Function to mark a link as expired in the UI
    function markLinkAsExpired(link) {
        link.addClass('osdp-link-expired');
        
        // Get the expiry date text before removing elements
        const expiryDate = link.find('.osdp-expiry-date').text();
        
        // Hide URL container
        link.find('.osdp-url-container').remove();
        
        // Update status and expiry row
        const statusExpiryRow = link.find('.osdp-status-expiry-row');
        statusExpiryRow.html(
            '<span class="status expired">Expired</span>' +
            '<span class="osdp-expiry-inline">' +
            '<small class="osdp-expired-text">Expired on: ' + expiryDate + '</small>' +
            '</span>'
        );
        
        // Hide date row
        link.find('.osdp-expiry-date-row').remove();
        
        // Remove edit form and actions
        link.find('.osdp-expiry-edit').remove();
        link.find('.osdp-actions').remove();
        
        // Update button text if no active links remain
        const activeLinks = $('#osdp-links-list .osdp-link:not(.osdp-link-expired)').length;
        if (activeLinks === 0) {
            $('#osdp-new-link').text('Generate Link');
        }
    }
    
    // Function to do multiple checks over a short period
    function checkExpiredLinksMultipleTimes() {
        // Check immediately
        checkExpiredLinks();
        // Check again after 100ms
        setTimeout(checkExpiredLinks, 100);
        // Check again after 300ms
        setTimeout(checkExpiredLinks, 300);
        // Check again after 500ms
        setTimeout(checkExpiredLinks, 500);
        // Check again after 1 second
        setTimeout(checkExpiredLinks, 1000);
        // Check again after 2 seconds
        setTimeout(checkExpiredLinks, 2000);
        // Check again after 3 seconds
        setTimeout(checkExpiredLinks, 3000);
        // Check again after 5 seconds
        setTimeout(checkExpiredLinks, 5000);
        // Check again after 10 seconds
        setTimeout(checkExpiredLinks, 10000);
    }
    
    // Check for expired links every second for real-time responsiveness
    setInterval(checkExpiredLinks, 1000);
    
    // Check immediately on page load
    setTimeout(checkExpiredLinks, 100);

    // Toggle new link form
    $(document).on('click', '#osdp-new-link', function(e) {
        e.preventDefault();
        const button = $(this);
        const form = $('#osdp-new-link-form');
        
        // Count only non-expired links
        const activeLinks = $('#osdp-links-list .osdp-link:not(.osdp-link-expired)').length;
        const defaultText = activeLinks > 0 ? 'New Link' : 'Generate Link';
        
        // Check button text to determine current state
        if (button.text() === 'Cancel') {
            // Form is open, close it
            form.slideUp();
            button.text(defaultText);
        } else {
            // Form is closed, open it
            form.slideDown();
            button.text('Cancel');
            // Reset custom datetime to 7 days from now when opening form
            const defaultDatetime = $('#osdp-default-datetime').val();
            $('#osdp-new-custom-datetime').val(defaultDatetime);
        }
    });

    // Cancel new link form
    $(document).on('click', '#osdp-cancel-link-btn', function(e) {
        e.preventDefault();
        $('#osdp-new-link-form').slideUp();
        const activeLinks = $('#osdp-links-list .osdp-link:not(.osdp-link-expired)').length;
        $('#osdp-new-link').text(activeLinks > 0 ? 'New Link' : 'Generate Link');
    });

    // Show/hide custom datetime input for new link
    $(document).on('change', '#osdp-new-expiry', function() {
        if ($(this).val() === 'custom') {
            // Reset to 7 days from now when showing custom datetime
            const defaultDatetime = $('#osdp-default-datetime').val();
            $('#osdp-new-custom-datetime').val(defaultDatetime);
            $('#osdp-new-custom-datetime-row').slideDown();
        } else {
            $('#osdp-new-custom-datetime-row').slideUp();
        }
    });

    // Create link with expiry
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
                const defaultDatetime = $('#osdp-default-datetime').val();
                $('#osdp-new-custom-datetime').val(defaultDatetime);
                $('#osdp-new-custom-datetime-row').hide();
                
                // Immediately check if the newly created link is expired
                const newLink = $('#osdp-links-list .osdp-link').first();
                const now = Math.floor(Date.now() / 1000);
                const expiryTimestamp = parseInt(newLink.attr('data-expires-at'));
                
                if (expiryTimestamp && !isNaN(expiryTimestamp) && expiryTimestamp <= now) {
                    // Link is already expired, mark it immediately
                    setTimeout(function() {
                        markLinkAsExpired(newLink);
                    }, 50);
                }
                
                // Check multiple times to catch links that expire very soon
                checkExpiredLinksMultipleTimes();
            } else {
                alert('Error: ' + (res.data.message || 'Unknown'));
            }
        }).always(function() {
            button.prop('disabled', false).text('Create Link');
        });
    });

    // Copy to clipboard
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

    // Edit expiry - show edit form
    $(document).on('click', '.osdp-edit-expiry-link', function(e) {
        e.preventDefault();
        const link = $(this).closest('.osdp-link');
        link.find('.osdp-status-expiry-row').hide();
        link.find('.osdp-expiry-date-row').hide();
        link.find('.osdp-expiry-edit').slideDown();
        $(this).closest('.osdp-actions').hide();
    });

    // Cancel expiry edit
    $(document).on('click', '.osdp-cancel-expiry', function(e) {
        e.preventDefault();
        const link = $(this).closest('.osdp-link');
        link.find('.osdp-expiry-edit').slideUp();
        link.find('.osdp-status-expiry-row').show();
        link.find('.osdp-expiry-date-row').show();
        link.find('.osdp-actions').show();
    });

    // Show/hide custom datetime input for edit expiry
    $(document).on('change', '.osdp-edit-expiry', function() {
        const customInput = $(this).closest('.osdp-expiry-edit').find('.osdp-edit-custom-datetime');
        if ($(this).val() === 'custom') {
            // Reset to 7 days from now when showing custom datetime in edit mode
            const defaultDatetime = $('#osdp-default-datetime').val();
            customInput.val(defaultDatetime);
            customInput.slideDown();
        } else {
            customInput.slideUp();
        }
    });

    // Save expiry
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
                // Update expiry display text (e.g., "Never", "7 days", etc.)
                link.find('.osdp-expiry-display').text(res.data.expiry_display);
                
                // Store the expiry timestamp for real-time checking
                // CRITICAL: Update this BEFORE checking for expiration
                if (res.data.expires_timestamp) {
                    link.attr('data-expires-at', res.data.expires_timestamp);
                } else {
                    link.removeAttr('data-expires-at');
                }
                
                // Handle the date/time row
                let dateRow = link.find('.osdp-expiry-date-row');
                
                if (res.data.expiry_date) {
                    // If date row doesn't exist, create it
                    if (dateRow.length === 0) {
                        const dateHtml = '<div class="osdp-expiry-date-row"><small class="osdp-expiry-date">' + res.data.expiry_date + '</small></div>';
                        link.find('.osdp-status-expiry-row').after(dateHtml);
                    } else {
                        // Update existing date text and show the row
                        dateRow.find('.osdp-expiry-date').text(res.data.expiry_date);
                        dateRow.css('display', 'block').show();
                    }
                } else {
                    // Hide the date row if no expiry date (e.g., "Never")
                    if (dateRow.length > 0) {
                        dateRow.hide();
                    }
                }
                
                // Hide edit form, show info
                link.find('.osdp-expiry-edit').slideUp();
                link.find('.osdp-status-expiry-row').show();
                link.find('.osdp-actions').show();
                
                // Immediately check if this specific link is expired
                const now = Math.floor(Date.now() / 1000);
                const expiryTimestamp = parseInt(link.attr('data-expires-at'));
                
                if (expiryTimestamp && !isNaN(expiryTimestamp) && expiryTimestamp <= now) {
                    // Link is already expired, mark it immediately
                    setTimeout(function() {
                        markLinkAsExpired(link);
                    }, 50);
                }
                
                // Check multiple times to catch links that expire very soon
                checkExpiredLinksMultipleTimes();
            } else {
                alert('Error: ' + (res.data.message || 'Failed to update expiry'));
            }
        }).always(function() {
            button.prop('disabled', false).text('Save');
        });
    });

    // Revoke/Delete link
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
                    const activeLinks = $('#osdp-links-list .osdp-link:not(.osdp-link-expired)').length;
                    if (activeLinks === 0) {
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
});