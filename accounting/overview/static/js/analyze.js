/**
 * Graphiques de la comptabilité.
 *
 * La classe prolonge `UtilChart` (main/main/static/js/chart.js) : les graphiques
 * génériques et les tracés partagés — couronne de libellés, pourcentages dans les parts,
 * contraste du texte — vivent là-bas et servent aux deux domaines. Ne sont définis ici que
 * les graphiques propres à la comptabilité.
 *
 * ⚠️ Deux conséquences à ne pas perdre de vue.
 *
 * Le nom de la classe doit rester distinct de celui du parent : les deux fichiers finissent
 * dans le même document dès qu'on navigue en AJAX de l'un à l'autre, et deux `class X` de même
 * nom au premier niveau d'un script classique lèvent un
 * `SyntaxError: Identifier 'X' has already been declared` qui annule tout le second fichier.
 *
 * Et `chart.js` doit être chargé AVANT ce fichier, sans quoi le `extends` lève un
 * `ReferenceError` qui annule celui-ci en entier. C'est pour cela que chaque
 * `\Asset::js('overview', 'analyze.js')` est précédé de `\Asset::js('main', 'chart.js')` :
 * Asset conserve l'ordre d'enregistrement, y compris dans le fichier minifié.
 */
class AccountingAnalyze extends UtilChart {

    /**
     * Les grands soldes de l'exercice, comparés à un autre exercice : deux barres par solde,
     * même teinte, foncée pour l'exercice affiché et pâle pour celui auquel on le compare.
     */
    static createBalances(target, labels, currentLabel, currentValues, comparisonLabel, comparisonValues) {

        const format = value => this.formatMoney(value);

        // barPercentage au-delà de 1 fait se chevaucher les deux barres ; le plugin décale ensuite
        // celle de l'exercice affiché, et son order plus faible la fait dessiner par-dessus.
        // Même recette que createDoubleBar().
        const datasets = [{
            label: currentLabel,
            data: currentValues,
            backgroundColor: '#1a6277',
            borderRadius: 3,
            barPercentage: comparisonValues ? 1.4 : 0.8,
            categoryPercentage: 0.5,
            order: 1
        }];

        if(comparisonValues) {
            datasets.push({
                label: comparisonLabel,
                data: comparisonValues,
                backgroundColor: '#ccdde2',
                borderRadius: 3,
                barPercentage: 1.4,
                categoryPercentage: 0.5,
                order: 2
            });
        }

        this.applyDefaults();

        new Chart(target, {
            type: 'bar',
            plugins: comparisonValues ? [{
                afterUpdate: chart => {
                    const meta = chart.getDatasetMeta(0);
                    meta.data.forEach(bar => bar.x += bar.width / 3);
                }
            }] : [],
            data: {
                labels: labels,
                datasets: datasets
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: {
                    duration: 0
                },
                scales: {
                    x: {
                        grid: {
                            display: false
                        }
                    },
                    y: {
                        ticks: {
                            callback: value => format(value)
                        },
                        grid: {
                            // Au-dessus du zero on gagne, en dessous on perd : c'est la lecture
                            // principale du graphique, la ligne est donc plus epaisse et plus sombre
                            color: context => context.tick.value === 0 ? '#111111' : 'rgba(0, 0, 0, 0.1)',
                            lineWidth: context => context.tick.value === 0 ? 2 : 1
                        }
                    }
                },
                plugins: {
                    legend: {
                        position: 'bottom'
                    },
                    tooltip: {
                        callbacks: {
                            label: context => context.dataset.label + ' : ' + format(context.raw)
                        }
                    }
                }
            }
        });

    }

    /**
     * Ce qui entre et ce qui sort, mois par mois : deux barres côte à côte, la lecture se fait
     * en comparant leurs hauteurs dans chaque mois.
     */
    static createMonthlyFlows(target, labels, incomeLabel, incomeValues, expenseLabel, expenseValues, incomeColor, expenseColor) {

        this.applyDefaults();

        new Chart(target, {
            type: 'bar',
            data: {
                labels: labels,
                // Vert émeraude et terracotta de la charte, pas le vert et le rouge des alertes :
                // des charges ne sont pas une anomalie à signaler comme une erreur. Les couleurs
                // sont surchargeables : sur la TVA, c'est la collectée qui coûte, pas la déductible.
                datasets: [
                    {
                        label: incomeLabel,
                        data: incomeValues,
                        backgroundColor: incomeColor || '#2FBB75',
                        borderRadius: 3
                    },
                    {
                        label: expenseLabel,
                        data: expenseValues,
                        backgroundColor: expenseColor || '#FF6A58',
                        borderRadius: 3
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: {
                    duration: 0
                },
                scales: {
                    x: {
                        grid: {
                            display: false
                        }
                    },
                    y: {
                        ticks: {
                            callback: value => this.formatMoney(value)
                        }
                    }
                },
                plugins: {
                    legend: {
                        position: 'bottom'
                    },
                    tooltip: {
                        callbacks: {
                            label: context => context.dataset.label + ' : ' + this.formatMoney(context.raw)
                        }
                    }
                }
            }
        });

    }

    /**
     * Deux mesures qui s'additionnent pour former un tout, empilées sur une même barre. À
     * n'employer que dans ce cas : deux séries côte à côte ou superposées disent « comparaison »,
     * ce qui serait faux ici.
     */
    static createStackedBreakdown(target, labels, totalLabel, firstLabel, firstValues, firstColor, secondLabel, secondValues, secondColor) {

        const wrapped = labels.map(label => this.wrapLabel(label, 24));

        const lines = Math.max(...wrapped.map(label => label.length));
        const perItem = Math.max(2.6, lines * 1.15 + 0.6);

        target.closest('.dashboard-chart').style.height = (4 + wrapped.length * perItem) + 'rem';

        this.applyDefaults();

        new Chart(target, {
            type: 'bar',
            data: {
                labels: wrapped,
                datasets: [
                    {
                        label: firstLabel,
                        data: firstValues,
                        backgroundColor: firstColor
                    },
                    {
                        label: secondLabel,
                        data: secondValues,
                        backgroundColor: secondColor
                    }
                ]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                animation: {
                    duration: 0
                },
                scales: {
                    x: {
                        stacked: true,
                        ticks: {
                            callback: value => this.formatMoney(value)
                        }
                    },
                    y: {
                        stacked: true,
                        grid: {
                            display: false
                        },
                        ticks: {
                            autoSkip: false
                        }
                    }
                },
                plugins: {
                    legend: {
                        position: 'bottom'
                    },
                    tooltip: {
                        // Sans mode index, seul le segment survolé remonte : impossible d'afficher
                        // le total de la barre, ni les deux parts ensemble
                        mode: 'index',
                        intersect: false,
                        callbacks: {
                            // Le libellé est un tableau de lignes, que Chart.js recollerait avec
                            // des virgules dans le titre
                            title: items => labels[items[0].dataIndex],
                            beforeBody: items => totalLabel + ' : ' + this.formatMoney(items.reduce((sum, item) => sum + item.raw, 0)),
                            label: context => context.dataset.label + ' : ' + this.formatMoney(context.raw)
                        }
                    }
                }
            }
        });

    }

    /**
     * Plusieurs séries mensuelles empilées : la hauteur de la barre donne le total, les segments
     * disent de quoi il est fait. Un seul graphique répond donc aux deux questions.
     *
     * ⚠️ Un segment négatif — un compte à découvert — descend sous zéro, la hauteur visible au-dessus
     * ne vaut alors plus le total. C'est l'infobulle qui porte le vrai total.
     */
    static createStackedMonthly(target, labels, series, totalLabel) {

        const colors = this.getDefaultColors();

        this.applyDefaults();

        new Chart(target, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: series.map((serie, i) => ({
                    label: serie.label,
                    data: serie.values,
                    backgroundColor: colors[i % colors.length]
                }))
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: {
                    duration: 0
                },
                scales: {
                    x: {
                        stacked: true,
                        grid: {
                            display: false
                        }
                    },
                    y: {
                        stacked: true,
                        ticks: {
                            callback: value => this.formatMoney(value)
                        },
                        grid: {
                            // Un compte qui passe sous zéro est à découvert : c'est la lecture
                            // principale, la ligne est donc plus épaisse
                            color: context => context.tick.value === 0 ? '#111111' : 'rgba(0, 0, 0, 0.1)',
                            lineWidth: context => context.tick.value === 0 ? 2 : 1
                        }
                    }
                },
                plugins: {
                    legend: {
                        position: 'bottom'
                    },
                    tooltip: {
                        mode: 'index',
                        intersect: false,
                        callbacks: {
                            beforeBody: items => totalLabel + ' : ' + this.formatMoney(items.reduce((sum, item) => sum + item.raw, 0)),
                            label: context => context.dataset.label + ' : ' + this.formatMoney(context.raw)
                        }
                    }
                }
            }
        });

    }

    /**
     * Une série qui passe de part et d'autre de zéro, chaque barre colorée selon son signe.
     * La ligne du zéro porte la lecture, elle est donc épaissie.
     */
    static createSignedBars(target, labels, label, values) {

        this.applyDefaults();

        new Chart(target, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: label,
                    data: values,
                    backgroundColor: values.map(value => value >= 0 ? '#FF6A58' : '#2FBB75'),
                    borderRadius: 3
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: {
                    duration: 0
                },
                scales: {
                    x: {
                        grid: {
                            display: false
                        }
                    },
                    y: {
                        ticks: {
                            callback: value => this.formatMoney(value)
                        },
                        grid: {
                            color: context => context.tick.value === 0 ? '#111111' : 'rgba(0, 0, 0, 0.1)',
                            lineWidth: context => context.tick.value === 0 ? 2 : 1
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: context => context.dataset.label + ' : ' + this.formatMoney(context.raw)
                        }
                    }
                }
            }
        });

    }

    /**
     * Le résultat cumulé depuis l'ouverture, et la même courbe sur l'exercice comparé : les deux
     * partent de zéro, l'écart entre elles se lit à n'importe quel mois de l'exercice.
     */
    static createCumulatedResult(target, labels, currentLabel, currentValues, comparisonLabel, comparisonValues) {

        const datasets = [{
            label: currentLabel,
            data: currentValues,
            backgroundColor: '#1a6277',
            borderColor: '#1a6277',
            fill: false,
            tension: 0.2
        }];

        if(comparisonValues) {
            // Même teinte pâle que les barres de comparaison des grands soldes : un aplat clair
            // suffit sur une barre, un trait a besoin d'être épaissi pour se lire
            datasets.push({
                label: comparisonLabel,
                data: comparisonValues,
                backgroundColor: '#ccdde2',
                borderColor: '#ccdde2',
                borderWidth: 3,
                fill: false,
                tension: 0.2
            });
        }

        this.applyDefaults();

        new Chart(target, {
            type: 'line',
            data: {
                labels: labels,
                datasets: datasets
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: {
                    duration: 0
                },
                scales: {
                    x: {
                        grid: {
                            display: false
                        }
                    },
                    y: {
                        ticks: {
                            callback: value => this.formatMoney(value)
                        },
                        grid: {
                            // Passer sous la ligne du zero, c'est perdre de l'argent sur l'exercice :
                            // elle est plus epaisse et plus sombre que les autres graduations
                            color: context => context.tick.value === 0 ? '#111111' : 'rgba(0, 0, 0, 0.1)',
                            lineWidth: context => context.tick.value === 0 ? 2 : 1
                        }
                    }
                },
                plugins: {
                    legend: {
                        position: 'bottom'
                    },
                    tooltip: {
                        callbacks: {
                            label: context => context.dataset.label + ' : ' + this.formatMoney(context.raw)
                        }
                    }
                }
            }
        });

    }

    /**
     * Une ventilation par poste, du plus gros au plus petit, en histogramme ou en camembert.
     * Les données restent sur le canvas pour que switchBreakdown() puisse redessiner sans
     * repasser par le serveur.
     */
    // Même forme de clé que les onglets du framework (Lime.Tab)
    static getBreakdownStorageKey() {
        return 'breakdown-chart-selected';
    }

    static createBreakdown(target, labels, currentLabel, currentValues, comparisonLabel, comparisonValues) {

        target.breakdown = {
            labels: labels,
            currentLabel: currentLabel,
            currentValues: currentValues,
            comparisonLabel: comparisonLabel,
            comparisonValues: comparisonValues
        };

        this.applyBreakdown(
            target.closest('.dashboard-breakdown'),
            localStorage.getItem(this.getBreakdownStorageKey()) || 'bar'
        );

    }

    /**
     * Le choix vaut pour toutes les ventilations, et il est retenu d'une visite à l'autre :
     * personne n'a envie de recliquer sur l'anneau à chaque chargement.
     */
    static switchBreakdown(button, type) {

        localStorage.setItem(this.getBreakdownStorageKey(), type);

        document.qsa('.dashboard-breakdown', card => this.applyBreakdown(card, type));

    }

    static applyBreakdown(card, type) {

        card.qsa('.dashboard-breakdown-switch a', button => button.classList.toggle('selected', button.dataset.type === type));

        const box = card.qs('.dashboard-chart');

        // Hauteur de départ pour l'anneau, le temps du premier rendu : fitPieHeight() l'ajuste
        // ensuite à ce qu'il y a réellement à dessiner. Celle de l'histogramme est calculée au
        // rendu, elle dépend du nombre de postes et de la longueur des libellés.
        if(type === 'doughnut') {
            box.style.height = '400px';
        }

        this.renderBreakdown(box.qs('canvas'), type);

    }

    static renderBreakdown(target, type) {

        const existing = Chart.getChart(target);

        if(existing) {
            existing.destroy();
        }

        if(type === 'doughnut') {
            this.renderBreakdownDoughnut(target);
        } else {
            this.renderBreakdownBars(target);
        }

    }

    /**
     * Barres horizontales : les libellés comptables sont trop longs pour tenir sous une barre
     * verticale.
     */
    static renderBreakdownBars(target) {

        const data = target.breakdown;

        // Chart.js coupe silencieusement un libellé trop long pour la place qu'il se réserve ;
        // découpé en lignes, il s'affiche en entier
        const labels = data.labels.map(label => this.wrapLabel(label, 24));

        // La hauteur doit suivre le libellé le plus haut, sinon les postes se chevauchent — un
        // « Immobilisations corporelles (biens vivants) » occupe trois lignes à lui seul
        const lines = Math.max(...labels.map(label => label.length));
        const perItem = Math.max(data.comparisonValues ? 2.8 : 2.6, lines * 1.15 + 0.6);

        target.closest('.dashboard-chart').style.height = (4 + labels.length * perItem) + 'rem';

        // Barres superposées plutôt que côte à côte, comme les grands soldes : l'écart entre les
        // deux exercices se lit d'un coup d'œil. Même recette que createBalances(), mais sur un
        // axe horizontal — c'est donc l'épaisseur (height) et la position y qui sont décalées.
        const datasets = [{
            label: data.currentLabel,
            data: data.currentValues,
            backgroundColor: '#1a6277',
            borderRadius: 3,
            barPercentage: data.comparisonValues ? 1.4 : 0.8,
            categoryPercentage: 0.6,
            order: 1
        }];

        if(data.comparisonValues) {
            datasets.push({
                label: data.comparisonLabel,
                data: data.comparisonValues,
                backgroundColor: '#ccdde2',
                borderRadius: 3,
                barPercentage: 1.4,
                categoryPercentage: 0.6,
                order: 2
            });
        }

        this.applyDefaults();

        new Chart(target, {
            type: 'bar',
            plugins: data.comparisonValues ? [{
                afterUpdate: chart => {
                    chart.getDatasetMeta(0).data.forEach(bar => bar.y += bar.height / 3);
                    // La barre du dessous descend un peu aussi, sinon il n'en dépasse qu'un filet
                    chart.getDatasetMeta(1).data.forEach(bar => bar.y += bar.height / 6);
                }
            }] : [],
            data: {
                labels: labels,
                datasets: datasets
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                animation: {
                    duration: 0
                },
                scales: {
                    x: {
                        ticks: {
                            callback: value => this.formatMoney(value)
                        }
                    },
                    y: {
                        grid: {
                            display: false
                        },
                        ticks: {
                            autoSkip: false
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: data.comparisonValues ? true : false,
                        position: 'bottom'
                    },
                    tooltip: {
                        callbacks: {
                            // Le libellé est un tableau de lignes, que Chart.js recollerait avec
                            // des virgules dans le titre
                            title: items => data.labels[items[0].dataIndex],
                            label: context => context.dataset.label + ' : ' + this.formatMoney(context.raw)
                        }
                    }
                }
            }
        });

    }

    /**
     * Un anneau ne montre qu'un exercice — deux séries n'auraient aucun sens — et que des parts
     * positives : un poste qui se solde en négatif n'est pas une part d'un tout. Le trou central
     * porte le total, les arcs assez larges portent leur pourcentage.
     */
    static renderBreakdownDoughnut(target) {

        const data = target.breakdown;
        const colors = this.getDefaultColors();

        const labels = [];
        const values = [];

        data.labels.forEach((label, i) => {
            if(data.currentValues[i] > 0) {
                labels.push(label);
                values.push(data.currentValues[i]);
            }
        });

        const total = values.reduce((sum, value) => sum + value, 0);
        const percents = values.map(value => Math.round(value / total * 100));

        this.applyDefaults();

        new Chart(target, {
            type: 'doughnut',
            plugins: [
                {
                    id: 'breakdownTotal',
                    afterDraw: chart => this.drawDoughnutTotal(chart, total)
                },
                {
                    id: 'breakdownLabels',
                    // Ici les valeurs sont des montants : c'est à l'appelant d'en tirer
                    // les pourcentages, les tracés partagés ne les devinent pas.
                    beforeLayout: chart => this.reservePieLabelSpace(chart, percents),
                    afterUpdate: chart => this.fitPieHeight(chart, percents),
                    afterDatasetsDraw: chart => this.drawPieLabels(chart, percents)
                }
            ],
            data: {
                labels: labels,
                datasets: [{
                    data: values,
                    backgroundColor: labels.map((label, i) => colors[i % colors.length]),
                    borderWidth: 2,
                    borderColor: 'white'
                }]
            },
            options: {
                cutout: '58%',
                responsive: true,
                maintainAspectRatio: false,
                animation: {
                    duration: 0
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: context => context.label + ' : ' + this.formatMoney(context.raw) + ' (' + Math.round(context.raw / total * 100) + ' %)'
                        }
                    }
                }
            }
        });

    }

    static drawDoughnutTotal(chart, total) {

        const arc = chart.getDatasetMeta(0).data[0];

        if(arc === undefined) {
            return;
        }

        const ctx = chart.ctx;

        ctx.save();
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';

        ctx.fillStyle = '#111111';
        ctx.font = 'bold 1.3rem "DM Sans", sans-serif';
        ctx.fillText(this.formatMoney(total), arc.x, arc.y - 4);

        ctx.fillStyle = this.getCssColor('var(--muted)');
        ctx.font = '0.85rem "DM Sans", sans-serif';
        ctx.fillText('Total', arc.x, arc.y + 18);

        ctx.restore();

    }

    /**
     * Un libellé découpé en lignes d'au plus maxLength caractères, sans couper de mot :
     * Chart.js rend un tableau de chaînes sur plusieurs lignes.
     */
    static wrapLabel(label, maxLength) {

        const lines = [];
        let current = '';

        label.split(' ').forEach(word => {

            if(current === '') {
                current = word;
            } else if((current + ' ' + word).length <= maxLength) {
                current += ' ' + word;
            } else {
                lines.push(current);
                current = word;
            }

        });

        if(current !== '') {
            lines.push(current);
        }

        return lines;

    }

    static formatMoney(value) {

        return visibleThousands(new Intl.NumberFormat('fr-FR', {
            style: 'currency',
            currency: 'EUR',
            maximumFractionDigits: 0
        }).format(value));

    }

    /**
     * Palette de ventilation, prise dans les tokens de la charte (reboot.css) plutôt que dans
     * un dégradé générique. L'ordre alterne froid et chaud pour que deux parts voisines de
     * l'anneau ne se confondent jamais.
     *
     * ⚠️ Doit rester identique à celle de main/main/static/js/chart.js : les deux
     * classes coexistent, et une même teinte doit dire la même chose partout.
     */
    static getDefaultColors() {

        return [
            '#1D4B53', // --color-brand, bleu canard foncé
            '#2FBB75', // --color-vert-emeraude
            '#FF6A58', // --color-terracota
            '#22829F', // --accounting-light
            '#8290FD', // --color-lavande
            '#B6231A', // --color-terracota
            '#676767', // --color-gris-charbon-clair
            '#A8B9AB'  // --color-vert-sauvage
        ];

    }

}