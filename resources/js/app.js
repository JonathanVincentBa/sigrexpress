import jQuery from 'jquery';
import select2 from 'select2';

window.$ = window.jQuery = jQuery;
select2(window, jQuery);

const getSelectElements = (root) => {
    if (root instanceof HTMLSelectElement) {
        return [root];
    }

    return Array.from(root.querySelectorAll?.('select') ?? []);
};

const callLivewireAction = (element, action, ...args) => {
    const componentElement = element.closest('[wire\\:id]');
    const componentId = componentElement?.getAttribute('wire:id');
    const component = componentId ? window.Livewire?.find(componentId) : null;

    if (!component) {
        console.error(`Cannot call Livewire action "${action}": component was not found.`);

        return;
    }

    component.$call(action, ...args).catch((error) => {
        console.error(`Livewire action "${action}" failed.`, error);
    });
};

const cleanupSelect2 = (select) => {
    const $select = jQuery(select);

    $select.off('.select2Livewire');

    if ($select.data('select2')) {
        $select.select2('destroy');

        return;
    }

    if ($select.hasClass('select2-hidden-accessible')) {
        $select
            .removeClass('select2-hidden-accessible')
            .removeAttr('aria-hidden')
            .removeAttr('tabindex')
            .next('.select2-container')
            .remove();
    }
};

const initializeSelect2 = (select) => {
    const $select = jQuery(select);

    if ($select.data('select2')) {
        $select.trigger('change.select2');

        return;
    }

    if ($select.hasClass('select2-hidden-accessible')) {
        cleanupSelect2(select);
    }

    const placeholderOption = select.options[0]?.value === '' ? select.options[0].textContent.trim() : null;
    const modal = select.closest('.modal, .resource-modal') || select.closest('.resource-modal-backdrop');

    const ajaxUrl = select.dataset.ajaxUrl;
    const select2Options = {
        width: '100%',
        minimumResultsForSearch: 0,
        allowClear: select.dataset.allowClear === 'true',
        placeholder: select.dataset.placeholder || placeholderOption || 'Selecciona una opción',
        dropdownParent: jQuery(modal || document.body),
        language: {
            noResults: () => 'No se encontraron resultados',
            removeAllItems: () => 'Eliminar todos los elementos',
            removeItem: () => 'Eliminar elemento',
            search: () => 'Buscar',
            searching: () => 'Buscando...',
            errorLoading: () => 'No se pudo cargar la búsqueda. Inténtalo nuevamente.',
            inputTooShort: () => 'Escribe al menos 2 caracteres para buscar.',
        },
    };

    if (ajaxUrl) {
        select2Options.minimumInputLength = 2;
        select2Options.ajax = {
            url: ajaxUrl,
            dataType: 'json',
            delay: 250,
            data: (params) => ({ term: String(params.term || '').trim() }),
            cache: true,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        };
    }

    $select.select2(select2Options);

    let changeQueued = false;
    $select.on('select2:select.select2Livewire select2:unselect.select2Livewire', () => {
        const wireModelAttribute = Array.from(select.attributes).find(({ name }) => name.startsWith('wire:model'));

        if (!wireModelAttribute || changeQueued) {
            return;
        }

        const modifiers = wireModelAttribute.name.split('.').slice(1);
        const updateImmediately = modifiers.includes('live') || modifiers.includes('change');
        const value = select.multiple
            ? Array.from(select.selectedOptions, ({ value: optionValue }) => optionValue)
            : select.value;

        changeQueued = true;
        queueMicrotask(() => {
            changeQueued = false;
            const ignoredBoundary = select.closest('[wire\\:ignore]');
            const componentElement = ignoredBoundary ? select.closest('[wire\\:id]') : null;
            const componentId = componentElement?.getAttribute('wire:id');
            const component = componentId ? window.Livewire?.find(componentId) : null;

            if (component) {
                component.$set(wireModelAttribute.value, value, updateImmediately);

                return;
            }

            const inlineChangeHandler = select.onchange;

            if (inlineChangeHandler) {
                select.onchange = null;
            }

            try {
                select.dispatchEvent(new Event('change', { bubbles: true }));
            } finally {
                if (inlineChangeHandler) {
                    select.onchange = inlineChangeHandler;
                }
            }
        });
    });

    if (select.dataset.livewireAction) {
        $select.on('select2:select.select2Livewire', (event) => {
            const selectedId = event.params?.data?.id;

            if (selectedId === undefined || selectedId === null) {
                console.error('Select2 returned a selection without an ID.');

                return;
            }

            select.dataset.searchTerm = '';
            callLivewireAction(select, select.dataset.livewireAction, selectedId);
        });
    }

    if (select.dataset.livewireClearAction) {
        $select.on('select2:clear.select2Livewire', () => {
            select.dataset.searchTerm = '';
            callLivewireAction(select, select.dataset.livewireClearAction);
        });
    }
};

const initializeSelect2s = (root = document) => {
    getSelectElements(root).forEach(initializeSelect2);
};

const refreshSelect2s = (root = document) => {
    getSelectElements(root).forEach((select) => {
        cleanupSelect2(select);
        initializeSelect2(select);
    });
};

const destroySelect2s = (root) => {
    getSelectElements(root)
        .filter((select) => jQuery(select).data('select2') || jQuery(select).hasClass('select2-hidden-accessible'))
        .forEach(cleanupSelect2);
};

const registerLivewireHooks = () => {
    if (!window.Livewire) {
        return;
    }

    window.Livewire.hook('morph.added', ({ el }) => initializeSelect2s(el));
    window.Livewire.hook('morph.removing', ({ el }) => destroySelect2s(el));
    window.Livewire.hook('morphed', ({ el }) => {
        refreshSelect2s(el);

        if (el.querySelector?.('[data-guide-calculations]')) {
            el.dispatchEvent(new CustomEvent('guide-calculations-refresh', { bubbles: true }));
        }
    });
    window.Livewire.hook('partial.morphed', ({ startNode, endNode }) => {
        for (let node = startNode.nextSibling; node && node !== endNode; node = node.nextSibling) {
            refreshSelect2s(node);
        }
    });
};

document.addEventListener('DOMContentLoaded', () => initializeSelect2s());
document.addEventListener('livewire:navigated', () => refreshSelect2s());

if (window.Livewire) {
    registerLivewireHooks();
} else {
    document.addEventListener('livewire:init', registerLivewireHooks, { once: true });
}

jQuery(document).on('shown.bs.modal.select2Init', '.modal, .resource-modal-backdrop', function () {
    initializeSelect2s(this);
});
