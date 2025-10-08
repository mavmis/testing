define(['jquery', 'core/ajax', 'core/notification'], function ($, Ajax, Notification) {
    return {
        init: function () {
            $(document).ready(function () {
                event();
                search();
                closeFiltersOnOutsideClick();
            });

            function search() {
                const inputField = $('#form_autocomplete_input-12345');
                const suggestionList = $('#form_autocomplete_suggestions-12345');
                const dropdownButton = $('#form_autocomplete_downarrow-12345');
                const examId = document.getElementById('change-user-select').getAttribute('data-examid');

                function getFilterFromURL() {
                    const urlParams = new URLSearchParams(window.location.search);
                    return urlParams.get('filter') || 'none';
                }

                inputField.on('input', function () {
                    const query = $(this).val().trim();
                    const filter = getFilterFromURL();

                    if (query.length > 0) {
                        fetchUsers(query, filter);
                    } else {
                        suggestionList.hide();
                    }
                });

                dropdownButton.on('click', function () {
                    const filter = getFilterFromURL();
                    fetchUsers('', filter);
                });

                function fetchUsers(query, filter) {
                    Ajax.call([{
                        methodname: 'exampractic_task_filter_users',
                        args: {examid: examId, filter: filter, query: query},
                        done: function (users) {
                            updateUserList(users);
                        },
                        fail: Notification.exception
                    }]);
                }

                function updateUserList(users) {
                    suggestionList.empty();

                    if (users.length === 0) {
                        suggestionList.append('<li class="form-autocomplete-suggestion no-users">Нет пользователей</li>');
                        suggestionList.show();
                        return;
                    }

                    users.forEach(user => {
                        const listItem = $('<li>')
                            .addClass('form-autocomplete-suggestion')
                            .attr('role', 'option')
                            .attr('data-value', user.id)
                            .text(user.fullname + ' ' + user.email)
                            .on('click', function () {
                                updateUrlWithUserId(user.id);
                            });

                        suggestionList.append(listItem);
                    });

                    suggestionList.show();
                }

                // Функция для обновления URL и редиректа
                function updateUrlWithUserId(userId) {
                    const currentUrl = new URL(window.location.href);
                    const params = currentUrl.searchParams;

                    params.set('userid', userId); // Обновляем userid

                    window.location.href = currentUrl.toString(); // Перезагрузка страницы
                }

                // Скрытие списка при клике вне его области
                $(document).on('click', function (event) {
                    if (!inputField.is(event.target) && !suggestionList.is(event.target) && !dropdownButton.is(event.target)) {
                        suggestionList.hide();
                    }
                });
            }

            function event() {
                $('[data-region="user-filters"]').on('click', function (event) {
                    event.preventDefault();
                    const filterDiv = $('#filter-configuration-12345');

                    if (filterDiv.css('display') === 'none') {
                        filterDiv.css('display', 'inline');
                        $(this).attr('aria-expanded', 'true');
                    } else {
                        filterDiv.css('display', 'none');
                        $(this).attr('aria-expanded', 'false');
                    }
                });

                $('[data-region="user-resettable"]').on('click', function () {
                    const userId = document.getElementById('change-user-select').getAttribute('data-currentuserid');
                    const currentUrl = new URL(window.location.href);
                    const params = currentUrl.searchParams;
                    params.delete('userid');
                    params.delete('filter');
                    params.set('userid', userId);
                    window.location.href = currentUrl.href;
                });

                const filterSelect = document.getElementById('filter-general-12345');
                const userId = document.getElementById('change-user-select').getAttribute('data-currentuserid');

                filterSelect.addEventListener('change', function () {
                    const selectedValue = this.value;
                    const currentUrl = new URL(window.location.href);
                    const params = currentUrl.searchParams;

                    params.delete('userid');
                    params.delete('filter');
                    params.set('userid', userId);
                    params.set('filter', selectedValue);

                    window.location.href = currentUrl.href;
                });
            }

            function closeFiltersOnOutsideClick() {
                $(document).on('click', function (event) {
                    const filterDiv = $('#filter-configuration-12345');
                    const filterButton = $('[data-region="user-filters"]');

                    if (!filterDiv.is(event.target) && filterDiv.has(event.target).length === 0 &&
                        !filterButton.is(event.target) && filterButton.has(event.target).length === 0) {
                        filterDiv.hide();
                    }
                });
            }
        }
    };
});
