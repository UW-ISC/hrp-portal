/* Contextual host; shares chat, operations and approval UI with Browse/Dashboard. */
(function () {
    'use strict';
    function init() {
        var host=document.querySelector('#wdt-editor-ai'), toggle=document.querySelector('.wdt-editor-ai-toggle');
        if(!host || !toggle)return;
        var stale=false, dirty=false;
        var root=host.closest('.wdt-editor-refresh'), close=host.querySelector('.wdt-editor-ai-close');
        function show(open){host.hidden=!open;toggle.setAttribute('aria-expanded',String(open));root.classList.toggle('wdt-ai-is-open',open);window.dispatchEvent(new Event('resize'));if(open)close.focus();else toggle.focus();}
        toggle.addEventListener('click',function(){show(host.hidden);});
        root.querySelectorAll('[data-wdt-open-tabella]').forEach(function(button){button.addEventListener('click',function(){show(true);});});close.addEventListener('click',function(){show(false);});
        host.addEventListener('keydown',function(event){if(event.key==='Escape'){event.stopPropagation();show(false);}});
        document.addEventListener('wdt-tabella-before-request',function(event){var live=event.detail && event.detail.mode==='live-appearance' && ((window.wdtTabellaLiveSimple && window.wdtTabellaLiveSimple.read()) || (window.wdtTabellaLiveAppearance && window.wdtTabellaLiveAppearance.read())); if(stale || (dirty && !(live && Number(live.table_id)===Number(event.detail.table_id)))){event.preventDefault();host.querySelector('.wdt-editor-ai-dirty').hidden=false;show(true);}});
        host.querySelector('.wdt-editor-ai-reload a').addEventListener('click',function(event){event.preventDefault();window.location.reload();});
        document.addEventListener('wdt-tabella-applied',function(){stale=true;host.querySelector('.wdt-editor-ai-reload').hidden=false;});
        root.addEventListener('click',function(event){if(stale && !host.contains(event.target) && event.target.closest('.wdt-apply,.wdt-save-data,#finishButton')){event.preventDefault();event.stopImmediatePropagation();show(true);}},true);
        document.addEventListener('wdt-tabella-live-appearance',function(event){if(event.detail && event.detail.canUndo){dirty=true;}});
        document.addEventListener('wdt-tabella-native-save',function(){
            if(stale || !window.wdtTabellaLiveSimple || !window.wdtTabellaLiveSimple.read())return;
            var save=root.querySelector('.wdt-save-data');
            if(!save || save.disabled)return;
            show(false);save.focus();save.click();
        });
        // The native editor owns unsaved form values. Never silently reload or overwrite them.
        root.addEventListener('change',function(event){if(!host.contains(event.target) && event.isTrusted){dirty=true;if(window.wdtTabellaLiveSimple && window.wdtTabellaLiveSimple.owns())return;host.querySelector('.wdt-editor-ai-dirty').hidden=false;host.querySelector('.wdt-editor-ai-reload').hidden=false;}});
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
}());
