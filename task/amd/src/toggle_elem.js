define(['jquery'], function ($) {
    return {
        init: function () {
            $('.toggle-description').on('click', function () {
                console.log('CLICK TAP toggle-description');
                var id = $(this).data('question-id');
                if (id) {
                    $('#desc-' + id).slideToggle();
                }
            });

            $('.toggle-hidden').on('click', function () {
                var $button = $(this);
                var targetId = $button.data('target');
                if (targetId && !$button.data('animating')) {
                    $button.data('animating', true);
                    $('#' + targetId).slideToggle({
                        duration: 400,
                        complete: function() {
                            var isExpanded = $button.data('expanded') === true;
                            $button.text(isExpanded ? '+' : '−');
                            $button.data('expanded', !isExpanded);
                            $button.data('animating', false);
                        }
                    });
                }
            });

        }
    };
});
