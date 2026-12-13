$(document).on('click', '.view', function () {
    commonAjax('GET', $('#getInfoRoute').val(), getDataRes, getDataRes, { 'id': $(this).data('id') });
});

function toggleResolved() {
    $('#progressModal .m-resolved').toggle($('#mStatus').val() === '1');
}
$(document).on('change', '#mStatus', toggleResolved);

function getDataRes(response) {
    if (!response || !response.data) {
        toastr.error((response && response.message) || 'Not found');
        return;
    }
    var modal = $('#progressModal');
    modal.find('form').trigger('reset');
    modal.find('.error-message').remove();
    modal.find('.is-invalid').removeClass('is-invalid');
    $('#id').val(response.data.id);
    $('#mStatus').val(response.data.status);
    $('#mAmount').val(response.data.amount);
    $('#mResolved').val(response.data.resolved_date ? String(response.data.resolved_date).slice(0, 10) : '');
    if (response.data.file_attach_file) {
        modal.find('.attach').attr('href', response.data.attach).text(response.data.file_attach_file.file_name);
    } else {
        modal.find('.attach').attr('href', '').text('');
    }
    if (response.data.file_attach_invoice) {
        modal.find('.invoice').attr('href', response.data.invoice).text(response.data.file_attach_invoice.file_name);
    } else {
        modal.find('.invoice').attr('href', '').text('');
    }
    modal.find('.issue_name').text(response.data.issue_name + ' · ' + response.data.property_name + (response.data.unit_name ? ' · ' + response.data.unit_name : ''));
    modal.find('.view_details').text(response.data.details);
    toggleResolved();
    modal.modal('show');
}
