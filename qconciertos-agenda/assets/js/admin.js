(function($){
    $(document).ready(function(){
        $('.qconciertos-set-now').on('click', function(e){
            e.preventDefault();
            var field = $('#' + $(this).data('target'));
            if(field.length){
                var now = new Date();
                field.val(now.toISOString().slice(0,16));
            }
        });
    });
})(jQuery);
