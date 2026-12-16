class Shop {

    static embed() {

        setInterval(() => {

            const height = qs('header').offsetHeight +  qs('main').offsetHeight;

            window.parent.postMessage({
                height: height
            },'*');

        }, 50);

    };

    static openDates(button) {

        qs('#shop-date-sheet', sheet => {

            sheet.hidden = false;

            if(sheet.classList.contains('util-sheet-inline') === false) {
                document.body.classList.add('shop-date-sheet-open');
            }

            if(sheet.dataset.loaded === undefined) {

                sheet.dataset.loaded = '0';

                new Ajax.Query(sheet)
                    .url(button.dataset.url)
                    .method('get')
                    .fetch()
                    .then(() => sheet.dataset.loaded = '1', () => delete sheet.dataset.loaded);

            }

        });

    };

    static closeDates() {

        qs('#shop-date-sheet', sheet => sheet.hidden = true);
        document.body.classList.remove('shop-date-sheet-open');

    };

    // Toutes les mesures, puis toutes les écritures : une lecture de géométrie entre deux écritures force une mise en page à chaque tuile
    static fitDates(band) {

        const tiles = Array.from(band.children);

        tiles.forEach(tile => tile.classList.remove('hide'));

        // offset* ignore les transformations que certains thèmes posent sur les tuiles, et que getBoundingClientRect() compterait
        const available = band.clientWidth;
        const lefts = tiles.map(tile => tile.offsetLeft - tiles[0].offsetLeft);
        const widths = tiles.map(tile => tile.offsetWidth);
        const gap = (tiles.length > 1) ? lefts[1] - widths[0] : 0;

        const keep = tiles.map(tile => tile.dataset.keep !== undefined);
        const reserved = [];

        for(let index = tiles.length - 1, width = 0; index >= 0; index--) {
            reserved[index] = width;
            width += keep[index] ? gap + widths[index] : 0;
        }

        const hidden = [];

        tiles.forEach((tile, index) => {

            if(
                keep[index] === false &&
                (hidden.length > 0 || lefts[index] + widths[index] + reserved[index] > available)
            ) {
                hidden.push(tile);
            }

        });

        hidden.forEach(tile => tile.classList.add('hide'));

        qs('#shop-date-all[data-fit]', button => button.classList.toggle('hide', hidden.length === 0));

    };

    static observeDates() {

        if(this.dateObserver !== undefined) {
            this.dateObserver.disconnect();
        }

        qs('.shop-header-date-days', band => {

            let width = null;

            // Poser hide change la hauteur de la bande, pas sa largeur : sans cette garde l'observateur se relancerait lui-même
            this.dateObserver = new ResizeObserver(entries => {

                const widthObserved = entries[0].contentRect.width;

                if(widthObserved !== width) {
                    width = widthObserved;
                    Shop.fitDates(band);
                }

            });

            this.dateObserver.observe(band);

            // Une police de la boutique qui arrive élargit les tuiles sans changer la largeur de la bande
            document.fonts.ready.then(() => {
                if(band.isConnected) {
                    Shop.fitDates(band);
                }
            });

        });

    };

}


document.addEventListener('navigation.wakeup', () => {

    document.body.classList.remove('shop-date-sheet-open');

    Shop.observeDates();

});

document.addEventListener('DOMContentLoaded', () => {

    if(document.body.dataset.template.includes('shop-embed')) {
        Shop.embed();
    }

});

// L'iframe d'une boutique intégrée a la hauteur de tout son contenu (Shop.embed()) : une liste
// ouverte en plein écran se centrerait au milieu de la boutique, loin de ce que le site en montre.
// Le script d'intégration envoie cette part visible à chaque défilement du site.
window.addEventListener('message', function(e) {

    if(
        e.source !== window.parent ||
        window.parent === window ||
        typeof e.data.top !== 'number' ||
        typeof e.data.visibleHeight !== 'number'
    ) {
        return;
    }

    Lime.Dropdown.visibleArea = {top: e.data.top, height: e.data.visibleHeight};

});