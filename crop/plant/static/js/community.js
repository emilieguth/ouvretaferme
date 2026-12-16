class PlantCommunity {

	/**
	 * Les deux onglets n'ont pas la même hauteur : quitter le bas des créneaux pour la
	 * conduite laisse le navigateur ramener le défilement à la fin d'une page plus courte,
	 * et la barre d'onglets finit au-dessus de l'écran, avec le début du nouvel onglet.
	 * Elle revient alors sous l'en-tête collant, dont la hauteur est sa marge de défilement
	 * (`--mainSticky`, nulle sur grand écran) ; tant qu'elle y est visible, rien ne bouge.
	 */
	static selectTab(item) {

		Lime.Tab.select(item);

		const tabs = item.closest('.tabs');

		if(tabs.getBoundingClientRect().top < parseFloat(getComputedStyle(tabs).scrollMarginTop)) {
			tabs.scrollIntoView({block: 'start', behavior: 'instant'});
		}

		PlantCommunity.followTab(tabs);

	}

	/**
	 * Un filtre recharge la page : son lien porte l'onglet ouvert pour qu'elle se rouvre dessus
	 * (`tab`, lu par `CommunityLib::getFilters()`). Lime.Tab ne retient qu'un onglet pour tout le
	 * navigateur, que la page d'une autre espèce ouverte à côté a pu changer entre-temps.
	 */
	static followTab(tabs) {

		const tab = tabs.qs('.tab-item.selected')?.dataset.tab;
		const follow = url => (tab === undefined) ? url.removeArgument('tab') : url.setArgument('tab', tab);

		const rewrite = link => link.href = follow(link.getAttribute('href'));
		const crop = tabs.closest('.community-crop');

		crop.qsa('.util-filter a.util-filter-option', rewrite);

		// La liste d'un jeton de filtre se cherche depuis le jeton : ouverte, elle vit dans `body`, et l'onglet cliqué
		// passe ici avant que le clic sur le document ne la referme et ne la rende à sa place.
		crop.qsa('.util-gestures-bar > .util-chip[data-dropdown]', chip => Lime.Dropdown.getListFromButton(chip).qsa('a.dropdown-item[data-ajax-keep-scroll]', rewrite));

	}

	/**
	 * Le survol d'une semaine d'implantation montre sa cohorte dans la bande des
	 * récoltes. Les cohortes sont déjà dans la page, cachées : il n'y a qu'à montrer
	 * la bonne et sa phrase, et à griser la courbe de l'espèce.
	 *
	 * Le mode ne s'allume qu'après une seconde continue sur la bande d'implantation,
	 * pour qu'un passage de la souris vers le bas de la page ne fasse pas clignoter la
	 * bande des récoltes. Une fois allumé, passer d'une semaine à l'autre est immédiat.
	 * Il reste allumé tant que la souris va de la bande d'implantation à celle des
	 * récoltes, puisque c'est là qu'on le lit, et s'éteint dès qu'elle sort des deux.
	 * Revenir dans la seconde le rallume sans attendre : la seconde d'attente écarte un
	 * passage, et qui déborde du bord de la bande en lisant n'est pas de passage.
	 *
	 * Au toucher, il n'y a pas de survol à attendre : la semaine touchée s'allume tout
	 * de suite. `pointerleave` part dès que le doigt se lève, c'est donc un toucher hors
	 * de la bande d'implantation qui éteint, écouté sur le document.
	 */
	static listenCohorts(chart) {

		const implantation = chart.querySelector('.community-chart-row.is-implantation');
		const harvest = chart.querySelector('.community-chart-row.is-harvest');

		if(implantation === null || harvest === null) {
			return;
		}

		let current = null;
		let active = false;
		let timer = null;

		const stop = () => {
			clearTimeout(timer);
			timer = null;
			active = false;
			PlantCommunity.hideCohort(chart);
		};

		implantation.addEventListener('pointerenter', e => {

			if(e.pointerType === 'touch') {
				return;
			}

			if(active) {
				clearTimeout(timer);
				timer = null;
				return;
			}

			if(timer !== null) {
				return;
			}

			timer = setTimeout(() => {

				timer = null;
				active = true;

				if(current !== null) {
					PlantCommunity.showCohort(chart, current);
				}

			}, 1000);

		});

		implantation.querySelectorAll('.community-chart-week[data-week]').forEach(week => {

			week.addEventListener('pointerenter', e => {

				current = week;

				if(e.pointerType === 'touch') {
					active = true;
				}

				if(active) {
					PlantCommunity.showCohort(chart, week);
				}

			});

		});

		const leave = e => {

			if(e.pointerType === 'touch') {
				return;
			}

			const inside = (e.relatedTarget instanceof Node && (implantation.contains(e.relatedTarget) || harvest.contains(e.relatedTarget)));

			// La seconde se compte sur la bande d'implantation seule : descendre sur les
			// récoltes avant qu'elle soit écoulée la remet à zéro.
			if(inside && active) {
				return;
			}

			if(inside) {
				clearTimeout(timer);
				timer = null;
				return;
			}

			current = null;
			clearTimeout(timer);
			timer = null;
			PlantCommunity.hideCohort(chart);

			if(active) {
				timer = setTimeout(() => {
					timer = null;
					active = false;
				}, 1000);
			}

		};

		implantation.addEventListener('pointerleave', leave);
		harvest.addEventListener('pointerleave', leave);

		const touch = e => {

			if(chart.isConnected === false) {
				document.removeEventListener('pointerdown', touch);
				return;
			}

			if(e.pointerType === 'touch' && implantation.contains(e.target) === false) {
				stop();
			}

		};

		document.addEventListener('pointerdown', touch);

	}

	/**
	 * Toute semaine grise la courbe de l'espèce et dit ce qu'elle a : une semaine vide
	 * ou sous le seuil n'a que sa phrase, ni cohorte ni lien.
	 */
	static showCohort(chart, week) {

		PlantCommunity.hideCohort(chart);

		chart.querySelectorAll('[data-cohort="'+ week.dataset.week +'"]').forEach(node => node.hidden = false);
		chart.querySelector('.community-chart-row.is-harvest .community-chart-scale:not([data-cohort])').hidden = true;

		week.classList.add('util-column-hover');
		chart.classList.add('has-cohort');

	}

	static hideCohort(chart) {

		if(chart.classList.contains('has-cohort') === false) {
			return;
		}

		chart.querySelectorAll('[data-cohort]').forEach(node => node.hidden = true);
		chart.querySelector('.community-chart-row.is-harvest .community-chart-scale:not([data-cohort])').hidden = false;
		chart.querySelectorAll('.community-chart-week.util-column-hover').forEach(week => week.classList.remove('util-column-hover'));

		chart.classList.remove('has-cohort');

	}

	/**
	 * En vue experte, la ligne d'un créneau désigne sa cohorte dans les deux courbes : survolée, ou ouverte
	 * d'un clic, elle grise les courbes de l'espèce et y trace ses plantations et ses récoltes, son nombre
	 * de cultures à la place de celui de l'espèce. Le survol l'emporte sur la ligne ouverte, et la
	 * souris qui quitte les lignes rend la dernière ouverte.
	 *
	 * Au toucher, il n'y a pas de survol : toucher une ligne l'ouvre et montre sa cohorte, la toucher de
	 * nouveau la referme. Un geste dans le pli, sur un bouton ou une variété, ne replie rien.
	 *
	 * Dans les courbes, la semaine d'implantation survolée ou touchée (`listenCohorts()`) a la main : le
	 * mois s'efface tant que la souris y est, et la feuille le cache tant que le graphique porte
	 * `has-cohort`, sans quoi deux cohortes se croiseraient dans la bande des récoltes.
	 */
	static listenLines(slots) {

		const chart = slots.querySelector('.community-chart');
		const lines = Array.from(slots.querySelectorAll('.community-line'));

		let hovered = null;
		let opened = lines.filter(line => line.classList.contains('is-open'));
		let inChart = false;

		const show = () => {

			const line = inChart ? null : (hovered ?? opened.at(-1) ?? null);
			const month = (line === null) ? null : line.dataset.month;

			lines.forEach(node => node.classList.toggle('is-selected', node === line));

			if(chart !== null) {
				chart.classList.toggle('has-month', month !== null);
				chart.querySelectorAll('.community-line-cohort, .community-line-cohort-scale').forEach(node => node.classList.toggle('is-shown', node.dataset.month === month));
			}

		};

		lines.forEach(line => {

			line.addEventListener('pointerenter', e => {

				if(e.pointerType === 'touch') {
					return;
				}

				hovered = line;
				show();

			});

			line.addEventListener('pointerleave', e => {

				if(e.pointerType === 'touch') {
					return;
				}

				if(hovered === line) {
					hovered = null;
				}

				show();

			});

			line.addEventListener('click', e => {

				if(e.target.closest('.community-line-fold') !== null) {
					return;
				}

				if(line.classList.toggle('is-open')) {
					opened.push(line);
				} else {
					opened = opened.filter(node => node !== line);
				}

				show();

			});

		});

		// Le pli d'une ligne donne ses semaines quand la feuille en a retiré une de la frise, faute de place (`CommunityUi::getSlotDurations()`).
		const fitDurations = () => {
			const hasHidden = lines.map(line => Array.from(line.querySelectorAll('.community-delay > span')).some(text => text.getClientRects().length === 0));
			lines.forEach((line, position) => line.classList.toggle('has-hidden-delay', hasHidden[position]));
		};

		new ResizeObserver(fitDurations).observe(slots);

		if(chart !== null) {

			chart.addEventListener('pointerenter', e => {

				if(e.pointerType === 'touch') {
					return;
				}

				inChart = true;
				show();

			});

			chart.addEventListener('pointerleave', e => {

				if(e.pointerType === 'touch') {
					return;
				}

				inChart = false;
				show();

			});

		}

		show();

	}

	/**
	 * Les créneaux d'une fiche sur une seule frise (`CommunityUi::getSheetSlots()`) : chaque créneau est déjà rendu, et
	 * choisir montre le sien en cachant les autres, sans rien demander au serveur. Le mois choisi teinte sa colonne et
	 * montre ses variétés ; l'axe et le bloc de création montrent la semaine visée quand elle a son créneau, le mois
	 * sinon. La souris vise une semaine en survolant la colonne de son mois ou l'axe sous elle, la colonne se partageant
	 * en autant de parts que le mois a de semaines, et la page la montre aussitôt. Le choix reste quand la souris s'en va
	 * après 150 ms sur la même semaine ; plus tôt, la page revient au choix précédent.
	 *
	 * Un clic sur l'axe le verrouille sur la semaine montrée, et l'entoure d'un cadre : le survol ne change plus rien,
	 * pour qu'en traversant d'autres mois vers « Créer une série » la souris garde la semaine. Un nouveau clic sur l'axe
	 * le libère. Un clic sur une colonne montre les variétés de son mois, la semaine visée avec lui quand l'axe est
	 * libre, sans rien verrouiller. Le doigt et le clavier choisissent le mois, à 360 px une semaine fait 5 px de large,
	 * et le clavier verrouille l'axe par Entrée ou Espace.
	 */
	static listenVariety(block) {

		const grid = block.querySelector('.community-variety-grid');
		const columns = Array.from(block.querySelectorAll('a.util-months-grid-column'));

		if(columns.length === 0) {
			return;
		}

		const frisesByWeek = JSON.parse(grid.dataset.varietyWeeks);
		const weeksByMonth = JSON.parse(grid.dataset.varietyMonths);
		const groups = Array.from(block.querySelectorAll('[data-variety-slot]'));
		const frises = Array.from(block.querySelectorAll('[data-variety-frise]'));
		const bars = Array.from(block.querySelectorAll('[data-variety-bar]'));
		const allColumns = Array.from(grid.querySelectorAll('.util-months-grid-column'));
		const rail = grid.querySelector('.community-variety-rail');

		// Ce que la page montre, [colonne, frise], et le dernier choix tenu
		let shown = [columns.find(link => link.classList.contains('selected')) ?? columns[0], frises.find(element => element.classList.contains('hide') === false)?.dataset.varietyFrise];
		let held = shown;
		let timer = null;

		// L'axe verrouillé, que le survol ne déplace plus
		let locked = false;

		const same = (a, b) => (a[0] === b[0] && a[1] === b[1]);

		const show = target => {

			if(same(target, shown)) {
				return;
			}

			shown = target;

			const [column, frise] = target;

			columns.forEach(link => link.classList.toggle('selected', link === column));
			bars.forEach(bar => bar.classList.toggle('util-bars-selected', bar.dataset.varietyBar === column.dataset.varietyGo));
			groups.forEach(group => group.classList.toggle('is-shown', group.dataset.varietySlot === column.dataset.varietyGo));
			frises.forEach(element => element.classList.toggle('hide', element.dataset.varietyFrise !== frise));

		};

		const wait = () => {
			clearTimeout(timer);
			timer = null;
		};

		// Un mois choisi au clic, au doigt ou au clavier ; l'axe verrouillé garde sa semaine
		const choose = target => {
			wait();
			show(locked ? [target[0], held[1]] : target);
			held = shown;
		};

		const lock = () => {
			wait();
			held = shown;
			locked = (locked === false);
			rail.classList.toggle('is-locked', locked);
		};

		const aim = target => {

			if(locked) {
				return;
			}

			// Un mois sans créneau ne vise rien, et le temps qu'on y passe ne tient pas la semaine d'avant
			if(target === null) {
				wait();
				return;
			}

			// La semaine montrée qui attend déjà de tenir, ou qui tient, ne repart pas de zéro
			if(same(target, shown) && (timer !== null || same(target, held))) {
				return;
			}

			show(target);

			wait();
			timer = setTimeout(() => {
				held = target;
				timer = null;
			}, 150);

		};

		// Les bords des colonnes, mesurés une fois, puis de nouveau quand la grille change de taille ou que le pointeur y
		// revient
		let edges = null;

		const measure = () => allColumns.map(element => {
			const box = element.getBoundingClientRect();
			return [element, box.left, box.right];
		});

		new ResizeObserver(() => edges = null).observe(grid);
		grid.addEventListener('pointerenter', () => edges = null);

		// La semaine sous le pointeur, dans la colonne de son mois, que le pointeur soit sur la colonne ou sur l'axe ; NULL
		// sur un mois qui n'a pas de créneau
		const at = event => {

			edges ??= measure();

			const edge = edges.find(([, left, right]) => (event.clientX >= left && event.clientX < right));

			if(edge === undefined || edge[0].dataset.varietyGo === undefined) {
				return null;
			}

			const [column, left, right] = edge;
			const weeks = weeksByMonth[column.dataset.month];
			const index = Math.min(weeks.length - 1, Math.max(0, Math.floor((event.clientX - left) / (right - left) * weeks.length)));

			return [column, frisesByWeek[weeks[index]]];

		};

		const month = column => [column, 'm' + column.dataset.month];

		grid.addEventListener('pointermove', event => {

			if(event.pointerType === 'mouse') {
				aim(at(event));
			}

		});

		// La souris qui sort avant que son choix tienne rend la page au choix tenu
		grid.addEventListener('pointerleave', event => {

			if(event.pointerType === 'mouse') {
				wait();
				show(held);
			}

		});

		grid.addEventListener('click', event => {

			// L'axe libéré reprend aussitôt la semaine sous la souris
			if(event.pointerType === 'mouse' && rail.contains(event.target)) {
				lock();
				aim(at(event));
				return;
			}

			const chosen = at(event);

			if(chosen !== null) {
				choose(event.pointerType === 'mouse' ? chosen : month(chosen[0]));
			}

		});

		columns.forEach(column => {

			column.addEventListener('keydown', event => {

				if(event.key === 'Enter' || event.key === ' ') {
					event.preventDefault();
					choose(month(column));
				}

			});

		});

		rail.addEventListener('keydown', event => {

			if(event.key === 'Enter' || event.key === ' ') {
				event.preventDefault();
				lock();
			}

		});

	}

}
