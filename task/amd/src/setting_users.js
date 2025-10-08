define(['jquery'], function ($) {
    return {
        init: function (data,) {
            $(document).ready(function () {
                event();
                postdata(data);
            });

            /**
             *
             * @param data
             */
            function postdata(data) {
                $('#add-user-btn').on('click', function () {
                    const sections = document.querySelectorAll('.old-user-list');
                    const addButton = document.getElementById('add-user-btn');
                    let selectedItems = $('.user-in-list.selected');

                    let arr = [];
                    selectedItems.each(function () {
                        arr.push($(this).find('.user-in-list--id').text());
                    });
                    if (arr.length === 0) {
                        return;
                    }

                    // Используем M.cfg.wwwroot для формирования URL
                    const url = `${M.cfg.wwwroot}/mod/exam/practic/task/update_ticket.php`;

                    $.ajax({
                        url: url,
                        method: 'POST',
                        data: {
                            action: 'add_user',
                            sesskey: M.cfg.sesskey, // Используем глобальную переменную sesskey
                            uid: arr,
                            tid: data.data.ticketid
                        },
                        success: function (response) {
                            if (response.action == 'add') {
                                update_ticket_list(arr);
                            }
                        },
                        error: function (error) {
                            console.error('Ошибка при выполнении запроса:', error);
                        }
                    });
                });

                $('#remove-user-btn').on('click', function () {
                    let selectedItems = $('.user-in-list.selected');

                    let arr = [];
                    selectedItems.each(function () {
                        const id = $(this).find('.user-in-list--id').text().trim();
                        if (id) {
                            arr.push(id);
                        }
                    });

                    if (arr.length === 0) {
                        return;
                    }

                    $.ajax({
                        url: 'http://moodle443/mod/exam/practic/task/update_ticket.php',
                        method: 'POST',
                        data: {
                            action: 'remove_user',
                            sesskey: data.sesskey,
                            uid: arr,
                            tid: data.data.ticketid
                        },
                        success: function (response) {
                            if (response && response.action === 'remove') {
                                update_old_ticket_list(arr);
                            }
                        }
                    });
                });

            }

            /**
             *
             */
            function event() {
                const sections = document.querySelectorAll('.user-list, .course-user-list');
                const addButton = document.getElementById('add-user-btn');
                const removeButton = document.getElementById('remove-user-btn');
                let ctrl = null;

                let activeSection = null;
                let item = null;

                sections.forEach(section => {
                    section.addEventListener('click', (event) => {
                        item = event.target;

                        if (item.tagName.toLowerCase() !== 'li') {
                            item = item.closest('li');
                        }

                        if (item) {
                            ctrl = event.ctrlKey;

                            if (activeSection && activeSection !== section) {
                                const previousItems = activeSection.querySelectorAll('li.selected');
                                previousItems.forEach(el => el.classList.remove('selected'));
                            }

                            activeSection = section;

                            if (ctrl) {
                                item.classList.toggle('selected');
                            } else {
                                const siblings = section.querySelectorAll('li');
                                siblings.forEach(sibling => sibling.classList.remove('selected'));

                                item.classList.add('selected');
                            }

                            if (section.classList.contains('course-user-list')) {
                                addButton.disabled = false;
                                removeButton.disabled = true;
                            } else if (section.classList.contains('user-list')) {
                                addButton.disabled = true;
                                removeButton.disabled = false;
                            }
                        }
                    });
                });
            }

            /**
             *
             // eslint-disable-next-line jsdoc/require-param-type
             * @param arr
             */
            // eslint-disable-next-line camelcase
            function update_old_ticket_list(arr) {
                const courseUserList = document.querySelector('.course-user-list');
                const items = document.querySelectorAll('.user-list .user-in-list');
                const nouser = courseUserList.querySelector('.no-user');

                // eslint-disable-next-line no-eq-null
                if (nouser != null) {
                    nouser.remove();
                }

                arr.forEach(id => {
                    let itemToMove = null;

                    items.forEach(item => {
                        const userIdElement = item.querySelector('.user-in-list--id');
                        if (userIdElement && userIdElement.textContent.trim() === id) {
                            itemToMove = item;
                        }
                    });

                    if (itemToMove) {
                        itemToMove.classList.remove('selected');
                        courseUserList.append(itemToMove);
                    }
                });

                if (document.querySelector('.user-list').children.length === 0) {
                    const courseUserList = document.querySelector('.user-list');
                    courseUserList.append(add_no_users());
                }

                const sortedItems = Array.from(courseUserList.children).sort((a, b) => {
                    // eslint-disable-next-line max-len
                    const idA = a.querySelector('.user-in-list--id') ? parseInt(a.querySelector('.user-in-list--id').textContent.trim()) : 0;
                    // eslint-disable-next-line max-len
                    const idB = b.querySelector('.user-in-list--id') ? parseInt(b.querySelector('.user-in-list--id').textContent.trim()) : 0;
                    return idA - idB;
                });
                sortedItems.forEach(item => {
                    courseUserList.appendChild(item);
                });
            }

            /**
             *
             // eslint-disable-next-line jsdoc/require-param-type
             * @param arr
             */
            // eslint-disable-next-line camelcase
            function update_ticket_list(arr) {
                const userList = document.querySelector('.user-list');
                const items = document.querySelectorAll('.course-user-list .user-in-list');
                const nouser = userList.querySelector('.no-user');

                // eslint-disable-next-line no-eq-null
                if (nouser != null) {
                    nouser.remove();
                }

                arr.forEach(id => {
                    let itemToMove = null;

                    items.forEach(item => {
                        const userIdElement = item.querySelector('.user-in-list--id');
                        if (userIdElement && userIdElement.textContent.trim() === id) {
                            itemToMove = item;
                        }
                    });

                    if (itemToMove) {
                        itemToMove.classList.remove('selected');
                        userList.append(itemToMove);
                    }
                });

                if (document.querySelector('.course-user-list').children.length === 0) {
                    const courseuserList = document.querySelector('.course-user-list');
                    courseuserList.append(add_no_users());
                }

                const sortedItems = Array.from(userList.children).sort((a, b) => {
                    // eslint-disable-next-line max-len
                    const idA = a.querySelector('.user-in-list--id') ? parseInt(a.querySelector('.user-in-list--id').textContent.trim()) : 0;
                    // eslint-disable-next-line max-len
                    const idB = b.querySelector('.user-in-list--id') ? parseInt(b.querySelector('.user-in-list--id').textContent.trim()) : 0;
                    return idA - idB;
                });

                sortedItems.forEach(item => {
                    userList.appendChild(item);
                });
            }

            /**
             *
             */
            // eslint-disable-next-line camelcase
            function add_no_users() {
                const li = document.createElement('li');
                li.classList.add('no-user');

                const span = document.createElement('span');
                span.classList.add('no-user--text');
                span.textContent = 'Нет пользователей';

                li.appendChild(span);
                return li;
            }
        }
    };
});
