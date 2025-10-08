define(['jquery'], function ($) {
    return {
        init: function (data) {
            $(document).ready(function () {
                event();
                postdata(data);
            });

            function postdata(data) {
                $('#add-question-btn').on('click', function () {
                    const selectedItems = $('.question-in-list.selected');
                    let arr = selectedItems.map(function () {
                        return $(this).find('.question-in-list--id').text().trim();
                    }).get();

                    if (arr.length === 0) return;

                    $.ajax({
                        url: `${M.cfg.wwwroot}/mod/exam/practic/task/update_ticket.php`,
                        method: 'POST',
                        data: {
                            action: 'add_question',
                            sesskey: data.sesskey,
                            qid: arr,
                            tid: data.data.ticketid
                        },
                        success: function (response) {
                            if (response.action === 'add') {
                                update_ticket_list(arr, 'question-list');
                            }
                        }
                    });
                });

                $('#remove-question-btn').on('click', function () {
                    const selectedItems = $('.question-in-list.selected');
                    let arr = selectedItems.map(function () {
                        return $(this).find('.question-in-list--id').text().trim();
                    }).get();

                    if (arr.length === 0) return;

                    $.ajax({
                        url: `${M.cfg.wwwroot}/mod/exam/practic/task/update_ticket.php`,
                        method: 'POST',
                        data: {
                            action: 'remove_question',
                            sesskey: data.sesskey,
                            qid: arr,
                            tid: data.data.ticketid
                        },
                        success: function (response) {
                            if (response && response.action === 'remove') {
                                update_ticket_list(arr, 'old-question-list');
                            }
                        }
                    });
                });
            }

            function event() {
                const sections = $('.question-list, .old-question-list');
                const addButton = $('#add-question-btn');
                const removeButton = $('#remove-question-btn');
                let activeSection = null;

                sections.on('click', 'li', function (event) {
                    const item = $(this);
                    const section = item.closest('ul');
                    const ctrl = event.ctrlKey;

                    if (activeSection && activeSection[0] !== section[0]) {
                        activeSection.find('li.selected').removeClass('selected');
                    }

                    activeSection = section;

                    if (ctrl) {
                        item.toggleClass('selected');
                    } else {
                        section.find('li').removeClass('selected');
                        item.addClass('selected');
                    }

                    const isOldList = section.hasClass('old-question-list');
                    addButton.prop('disabled', !isOldList);
                    removeButton.prop('disabled', isOldList);
                });
            }

            function update_ticket_list(arr, targetListClass) {
                const targetList = $(`.${targetListClass}`);
                const otherListClass = (targetListClass === 'question-list') ? '.old-question-list' : '.question-list';
                const itemsToMove = [];

                $(`${otherListClass} .question-in-list`).each(function () {
                    const $this = $(this);
                    const questionId = $this.find('.question-in-list--id').text().trim();
                    if (arr.includes(questionId)) {
                        itemsToMove.push($this);
                    }
                });

                itemsToMove.forEach($item => {
                    $item.removeClass('selected').hide('fast', function () {
                        $item.appendTo(targetList).show('fast');
                        sortItems(targetList);
                        checkIfEmpty(otherListClass);
                        checkIfEmpty(targetListClass);
                    });
                });

                function sortItems(list) {
                    const sortedItems = $(list).children(':not(.no-question)').sort((a, b) => {
                        const idA = parseInt($(a).find('.question-in-list--id').text().trim()) || 0;
                        const idB = parseInt($(b).find('.question-in-list--id').text().trim()) || 0;
                        return idA - idB;
                    });
                    $(list).append(sortedItems);
                }

                function checkIfEmpty(listClass) {
                    const list = $(`.${listClass}`);
                    if (list.children(':not(.no-question)').length === 0) {
                        list.append(add_no_question());
                    } else {
                        list.find('.no-question').remove();
                    }
                }
            }

            function add_no_question() {
                const li = $('<li class="no-question"><span class="no-question--text">Нет вопросов</span></li>');
                return li;
            }
        }
    };
});
