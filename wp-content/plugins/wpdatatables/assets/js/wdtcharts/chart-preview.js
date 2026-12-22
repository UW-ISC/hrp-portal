/* Opt-in presentation controller. All transitions and validation use the native wizard. */
(function ($) {
    'use strict';
    $(function () {
        var root = document.querySelector('.wdt-editor-refresh #wdt-chart-wizard-body');
        if (!root) return;
        var next = $('#wdt-chart-wizard-next-step'), previous = $('#wdt-chart-wizard-previous-step');
        var baseline = null;
        function snapshot() {
            return JSON.stringify({type:$(root).find('.wdt-chart-wizard-chart-selecter-block .card.selected').attr('data-type')||'',range:(window.constructedChartData||{}).range_data||[],fields:$(root).find('input,select,textarea').not('#wp-data-chart-id').map(function(){return [this.id,this.type==='checkbox'?this.checked:$(this).val()];}).get(),columns:$(root).find('.wdt-chart-wizard-chosen-columns-container .chart-column-block').map(function(){return this.dataset.orig_header||this.textContent;}).get()});
        }
        function dirty(){return baseline !== null && snapshot() !== baseline;}
        document.addEventListener('wdt-chart-preview-ready',function(){if(baseline===null)baseline=snapshot();});
        document.addEventListener('wdt-chart-saved',function(){baseline=snapshot();schedule();});
        var close=document.querySelector('.wdt-backend-chart-close');
        close.addEventListener('click',function(event){
            event.preventDefault();event.stopPropagation();
            if(!dirty()){location.href=$('#wdt-browse-charts-url').val();return;}
            var modal=$('#wdt-backend-close-modal');
            modal.find('.modal-title').text(wdtChartPreviewLabels.discardTitle);
            modal.find('.modal-body small').text($('#wp-data-chart-id').val()?wdtChartPreviewLabels.discardText:wdtChartPreviewLabels.discardNewText);
            modal.find('#wdt-backend-continue-button').text(wdtChartPreviewLabels.keepEditing);
            modal.find('#wdt-backend-close-button').text(wdtChartPreviewLabels.discard).off('click.wdtPreview').on('click.wdtPreview',function(){baseline=null;location.href=$('#wdt-browse-charts-url').val();});
            modal.attr('aria-hidden','false').modal('show');
        });
        window.addEventListener('beforeunload',function(event){if(dirty()){event.preventDefault();event.returnValue='';}});
        var target = null, queued = false, furthest = 1, deadline = 0;
        var steps = Array.from(root.querySelectorAll('.chart_wizard_breadcrumbs_block'));
        var buttons = steps.map(function (step, index) {
            var button = document.createElement('button');
            button.type = 'button'; button.textContent = (index + 1) + '. ' + step.textContent;
            step.textContent = ''; step.appendChild(button);
            button.addEventListener('click', function () {
                // The final step is a save result, never an automatic navigation target.
                if(index===4 && $('#wp-data-chart-id').val() && !dirty()){
                    target=null; $(root).find('.chart-wizard-step').hide();$(root).find('.chart-wizard-step.step5').show();
                    steps.forEach(function(s){s.classList.remove('active');});steps[4].classList.add('active');
                    $('#wdt-chart-shortcode-id').text('[wpdatachart id='+parseInt($('#wp-data-chart-id').val(),10)+']');
                    next.hide();$('#finishButton').show();previous.show();schedule();
                } else if (index < 4 && index + 1 <= furthest) navigate(index + 1);
            });
            return button;
        });
        next.parent().addClass('wdt-chart-navigation');
        [['#wdt-add-all-chart-columns','.existing-columns .card-header'],['#wdt-remove-all-chart-columns','.chosen_columns .card-header']].forEach(function(pair){
            var button=$(pair[0]); button.text(button.attr('data-original-title')).addClass('wdt-chart-bulk-columns').appendTo($(root).find(pair[1]));
        });
        var hint = document.createElement('p');
        hint.className = 'wdt-chart-column-hint'; hint.textContent = wdtChartPreviewLabels.columns;
        root.querySelector('.wdt-chart-column-picker-container').before(hint);
        function current() {
            return steps.findIndex(function (step) { return step.classList.contains('active'); }) + 1;
        }
        function refresh() {
            queued = false;
            var step = current();
            furthest = Math.max(furthest, step);
            buttons.forEach(function (button, index) {
                var active = index + 1 === step;
                if (button.getAttribute('aria-current') !== (active ? 'step' : 'false')) button.setAttribute('aria-current', active ? 'step' : 'false');
                button.disabled = index === 4 ? (!$('#wp-data-chart-id').val() || dirty()) : index + 1 > furthest;
            });
            close.textContent=$('#wp-data-chart-id').val()?wdtChartPreviewLabels.close:wdtChartPreviewLabels.cancel;
            hint.hidden = step !== 3;
            root.querySelectorAll('.chart-column-block').forEach(function (column) {
                column.setAttribute('role', 'button'); column.tabIndex = 0;
            });
            if (target === null) return;
            if (Date.now() > deadline || step === target) { target = null; return; }
            if (step > target) { previous.trigger('click'); return; }
            if (step > 0 && step < 4 && next.is(':visible') && !next.prop('disabled')) next.trigger('click');
        }
        function schedule() {
            if (!queued) { queued = true; window.requestAnimationFrame(refresh); }
        }
        function navigate(step) { target = step; deadline = Date.now() + 20000; schedule(); }
        // Observe native readiness, including asynchronous column/render loading; no polling.
        var observer = new MutationObserver(schedule);
        steps.forEach(function (step) { observer.observe(step, {attributes:true, attributeFilter:['class']}); });
        observer.observe(next[0], {attributes:true, attributeFilter:['style','disabled','class']});
        observer.observe(root.querySelector('.wdt-chart-column-picker-container'), {childList:true, subtree:true});
        $(root).on('keydown', '.chart-column-block, .wdt-chart-wizard-chart-selecter-block .card', function (event) {
            if (event.key !== 'Enter' && event.key !== ' ') return;
            event.preventDefault(); this.click();
        });
        root.querySelectorAll('.wdt-chart-wizard-chart-selecter-block .card').forEach(function (card) { card.setAttribute('role','button'); card.tabIndex = 0; });
        $(root).on('input change', 'input,select,textarea', schedule);
        if(!$('#wp-data-chart-id').val())baseline=snapshot();
        refresh();
        if ($('#wp-data-chart-id').val()) navigate(4);
    });
})(jQuery);
