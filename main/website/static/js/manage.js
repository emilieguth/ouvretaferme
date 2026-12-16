class WebsiteManage {

    static changeUrlAuto(fieldAuto) {

        const fieldUrl = fieldAuto.firstParent('.webpage-write-url').qs('[name="url"]');

        if(fieldAuto.checked) {
            fieldUrl.classList.add('disabled');
            this.updateUrlAuto();
        } else {
            fieldUrl.classList.remove('disabled');
        }

    }

    static changeAddress(field) {

        const warning = field.firstParent('[data-wrapper]').qs('.website-write-address-warning');

        (field.value !== field.defaultValue) ?
            warning.classList.remove('hide') :
            warning.classList.add('hide');

    }

    static updateUrlAuto(value) {

        const fieldTitle = qs('#webpage-create [name="title"]');
        const fieldUrl = qs('#webpage-create [name="url"]');

        if(fieldUrl.classList.contains('disabled') === false) {
            return;
        }

        // Une valeur posée par le script ignore le maxlength du champ, que le schéma fixe : la coupe se fait ici,
        // au dernier tiret qui tient dans la borne pour ne pas couper un mot, à la borne si un seul mot la dépasse.
        let url = fieldTitle.value.toFqn();
        const max = fieldUrl.maxLength;

        if(url.length > max) {

            const dash = url.substring(0, max + 1).lastIndexOf('-');

            if(dash > 0) {
                url = url.substring(0, dash);
            } else {
                url = url.substring(0, max);
            }

        }

        fieldUrl.value = url;

    }
    
    static initMenuEditor() {

        const editor = qs('#website-menu-editor');

        if(editor === null || editor.dataset.ready === '1') {
            return;
        }

        editor.dataset.ready = '1';

        WebsiteManage.refreshMenuLevels();

        editor.qsa('.website-menu-editor-list').forEach(list => {

            const isRoot = list.classList.contains('website-menu-editor-children') === false;

            new Sortable(list, {
                group: 'website-menu',
                handle: isRoot ? '.website-menu-editor-handle-root' : '.website-menu-editor-handle-child',
                draggable: '.website-menu-editor-item',
                ghostClass: 'util-drag-ghost',
                chosenClass: 'util-drag-chosen',
                forceFallback: true,
                fallbackOnBody: true,
                emptyInsertThreshold: 20,

                onStart: e => {

                    const editor = qs('#website-menu-editor');
                    const hasChildren = e.item.qs('.website-menu-editor-children')?.children.length > 0;

                    const entry = e.item.qs('.website-menu-editor-entry');

                    editor.style.setProperty('--util-drag-zone-height', entry.getBoundingClientRect().height + 'px');

                    // Une entrée ne se dépose ni sous elle-même, ni dans un sous-menu d'un sous-menu, ni sous une autre quand
                    // elle porte déjà un sous-menu, ce que onMove refuse aussi : la zone vide de ces branches reste cachée
                    // pendant le geste. Une branche qui a des entrées n'est pas marquée, util-drag-out l'estomperait.
                    editor.qsa('.util-deck-branch', branch => {

                        const isEmpty = branch.qs('.util-drag-zone').children.length === 0;
                        const isOut = (hasChildren || e.item.contains(branch) || branch.parentElement.closest('.website-menu-editor-children') !== null);

                        branch.classList.toggle('util-drag-out', isEmpty && isOut);

                    });

                    editor.classList.add('util-dragging');

                },
                onMove: e => {

                    const isChildZone = e.to.classList.contains('website-menu-editor-children');
                    const hasChildren = e.dragged.qs('.website-menu-editor-children')?.children.length > 0;

                    return (isChildZone && hasChildren) === false;

                },
                onEnd: () => {
                    const editor = qs('#website-menu-editor');

                    editor.style.removeProperty('--util-drag-zone-height');
                    editor.classList.remove('util-dragging');
                    editor.qsa('.util-deck-branch.util-drag-out', branch => branch.classList.remove('util-drag-out'));

                    WebsiteManage.refreshMenuLevels();
                    WebsiteManage.saveMenuOrder();
                }
            });

        });

    }

    static refreshMenuLevels() {

        qs('#website-menu-editor').qsa('.website-menu-editor-item').forEach(item => {

            const handle = item.querySelector(':scope > .website-menu-editor-entry .util-drag-handle');

            if(handle === null) {
                return;
            }

            const isChild = item.parentElement.classList.contains('website-menu-editor-children');

            handle.classList.toggle('website-menu-editor-handle-root', isChild === false);
            handle.classList.toggle('website-menu-editor-handle-child', isChild);

        });

    }

    static saveMenuOrder() {

        const editor = qs('#website-menu-editor');
        const positions = [];

        editor.qsa('.website-menu-editor-item').forEach(item => {

            const list = item.parentElement;

            positions.push({
                id: parseInt(item.dataset.id),
                parent: list.dataset.parent ? parseInt(list.dataset.parent) : null
            });

        });

        new Ajax.Query()
            .url('/website/menu:doUpdatePositions')
            .body({
                structure: editor.dataset.structure,
                id: editor.dataset.website,
                positions: JSON.stringify(positions)
            })
            .fetch();

    }

}

document.delegateEventListener('input', '#webpage-create [name="title"]', () => {

    WebsiteManage.updateUrlAuto();

});

document.addEventListener('navigation.wakeup', () => WebsiteManage.initMenuEditor());
