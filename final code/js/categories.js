// Set up the category page after it has loaded.
$(function () {
    // Keep references to the category table and form.
    const $table = $('#categoryTableBody');
    const $form = $('#categoryForm');
    const modalElement = document.getElementById('categoryModal');
    const categoryModal = bootstrap.Modal.getOrCreateInstance(modalElement);

    // Show a message above the page or inside the form.
    function showAlert($element, message, type) {
        $element.removeClass('d-none alert-success alert-danger alert-warning')
            .addClass(`alert-${type}`)
            .text(message);
    }

    function clearAlert($element) {
        // Clear an old message.
        $element.addClass('d-none').text('');
    }

    // Show an error or return to login if the user has signed out.
    function reportRequestError(xhr, fallback) {
        if (xhr.status === 401) {
            window.location.href = 'login.html';
            return;
        }
        showAlert($('#categoryAlert'), xhr.responseJSON?.message || fallback, 'danger');
    }

    // Show the signed-in person's name in the page header.
    function loadIdentity() {
        $.getJSON('php/data/get_user_session.php')
            .done(function (user) {
                if (!user.authenticated) {
                    window.location.href = 'login.html';
                    return;
                }
                const fullName = `${user.first_name || ''} ${user.last_name || ''}`.trim();
                $('#navFullName').text(fullName || 'User');
                $('#navUserRole').text(user.role || 'Staff');
            })
            .fail(function () {
                window.location.href = 'login.html';
            });
    }

    // Load the latest categories and show them in the table.
    function loadCategories() {
        // Show a loading message while the list is being fetched.
        $table.html('<tr><td colspan="4" class="text-center text-muted py-4">Loading categories...</td></tr>');
        $.getJSON('php/data/get_categories.php')
            .done(function (response) {
                const categories = response.categories || [];
                // Show how many categories are in the list.
                $('#categoryCount').text(`${categories.length} categor${categories.length === 1 ? 'y' : 'ies'}`);
                $table.empty();
                // Explain when there are no categories yet.
                if (!categories.length) {
                    $table.append($('<tr>').append(
                        $('<td colspan="4">').addClass('text-center text-muted py-4')
                            .text('No categories have been added yet.')
                    ));
                    return;
                }

                // Add each category and its Edit and Delete buttons.
                categories.forEach(function (category) {
                    const $actions = $('<td>').addClass('text-end text-nowrap')
                        .append($('<button type="button">').addClass('btn btn-sm btn-outline-primary me-1 edit-category')
                            .text('Edit').data('category', category))
                        .append($('<button type="button">').addClass('btn btn-sm btn-outline-danger delete-category')
                            .text('Delete').data('category', category));
                    $table.append($('<tr>')
                        .append($('<td>').addClass('fw-semibold').text(category.name))
                        .append($('<td>').text(category.description || ''))
                        .append($('<td>').addClass('text-center').text(category.product_count))
                        .append($actions));
                });
            })
            .fail(function (xhr) {
                // Show an error in the table and return to login if needed.
                $table.empty().append($('<tr>').append(
                    $('<td colspan="4">').addClass('text-center text-danger py-4')
                        .text(xhr.responseJSON?.message || 'Could not load categories.')
                ));
                reportRequestError(xhr, 'Could not load categories.');
            });
    }

    // Clear the form so it is ready to add a category.
    function resetForm() {
        $form[0].reset();
        $('#categoryId').val('');
        $('#categoryModalTitle').text('Add Category');
        clearAlert($('#categoryFormAlert'));
    }

    // Open a blank form when Add Category is clicked.
    $('#addCategoryButton').on('click', function () {
        resetForm();
        categoryModal.show();
    });

    // Fill the form with the selected category for editing.
    $table.on('click', '.edit-category', function () {
        const category = $(this).data('category');
        resetForm();
        $('#categoryModalTitle').text('Edit Category');
        $('#categoryId').val(category.id);
        $('#categoryName').val(category.name);
        $('#categoryDescription').val(category.description || '');
        categoryModal.show();
    });

    // Save a new category or changes to an existing one.
    $form.on('submit', function (event) {
        // Keep the page open while the form is saved.
        event.preventDefault();
        clearAlert($('#categoryFormAlert'));
        // Disable the button so the form cannot be sent twice.
        const $submit = $('#saveCategoryButton').prop('disabled', true);

        $.ajax({
            url: 'php/ac/save_category.php',
            method: 'POST',
            data: $form.serialize(),
            dataType: 'json'
        }).done(function (response) {
            // Close the form, show the result, and reload the list.
            categoryModal.hide();
            showAlert($('#categoryAlert'), response.message, 'success');
            loadCategories();
        }).fail(function (xhr) {
            // Keep the form open and show why the save failed.
            showAlert($('#categoryFormAlert'), xhr.responseJSON?.message || 'Could not save category.', 'danger');
        }).always(function () {
            // Allow the form to be sent again.
            $submit.prop('disabled', false);
        });
    });

    // Ask before deleting the selected category.
    $table.on('click', '.delete-category', function () {
        const category = $(this).data('category');
        if (!window.confirm(`Delete category "${category.name}"?`)) return;

        $.ajax({
            url: 'php/ac/delete_category.php',
            method: 'POST',
            data: { id: category.id },
            dataType: 'json'
        }).done(function (response) {
            // Show the result and reload the list.
            showAlert($('#categoryAlert'), response.message, 'success');
            loadCategories();
        }).fail(function (xhr) {
            // Show why deletion failed or return to login if needed.
            reportRequestError(xhr, 'Could not delete category.');
        });
    });

    // Clear the form when the window closes.
    $(modalElement).on('hidden.bs.modal', resetForm);

    // Load the user's name and the category list when the page opens.
    loadIdentity();
    loadCategories();
});
