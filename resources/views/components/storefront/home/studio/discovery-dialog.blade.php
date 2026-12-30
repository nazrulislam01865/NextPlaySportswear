@props(['identifier'])
<dialog class="np-discovery__dialog" data-discovery-dialog aria-labelledby="np-disc-dialog-{{ $identifier }}-title">
    <header class="np-discovery__dialog-head">
        <h2 id="np-disc-dialog-{{ $identifier }}-title" data-discovery-dialog-title></h2>
        <button type="button" class="np-discovery__close" data-discovery-close aria-label="Close preview" autofocus>
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
        </button>
    </header>
    <div data-discovery-dialog-body></div>
</dialog>
