/**
 * Une liste rangée à la poignée (`\main\SortUi`), qui enregistre son ordre à chaque dépôt.
 *
 * Les envois d'une liste partent l'un après l'autre, chacun avec l'ordre lu à son dépôt : une
 * ligne tenue pendant un envoi a déjà été déplacée par Sortable, et l'ordre lu à ce moment serait
 * celui d'un geste inachevé. La liste retient l'ordre que le serveur a accepté en dernier, et le
 * reprend à la dernière réponse quand un refus, une coupure ou une erreur HTTP l'a laissée sur un
 * autre. Une réponse perdue après l'écriture laisse l'ancien ordre affiché jusqu'au geste suivant,
 * et une réponse qui n'aboutit jamais retient les envois suivants de la liste.
 */
class MainSort {

	// liste => {saved, pending, dragging, queue}
	static lists = new WeakMap();

	static init(node) {

		const sortable = MainSort.create(node, '[data-sort-id]', {
			onStart: () => MainSort.start(node),
			onEnd: e => {

				MainSort.getState(node).dragging = false;

				if(e.oldIndex === e.newIndex) {
					MainSort.settle(node);
				} else {
					MainSort.save(node);
				}

			}
		});

		if(sortable !== null) {
			MainSort.lists.set(node, MainSort.lists.get(node) ?? {saved: null, pending: 0, dragging: false, queue: Promise.resolve()});
		}

	}

	/**
	 * Le seul `new Sortable(` du socle. Une liste rendue de nouveau par un `onrender` garde le
	 * Sortable qu'elle a : un second enregistrerait chaque dépôt deux fois.
	 */
	static create(node, draggable, options = {}) {

		if(Sortable.get(node)) {
			return null;
		}

		return new Sortable(node, {
			handle: node.dataset.sortHandle || '.util-drag-handle',
			draggable: draggable,
			ghostClass: 'util-drag-ghost',
			chosenClass: 'util-drag-chosen',
			forceFallback: true,
			fallbackOnBody: true,
			...options
		});

	}

	static getState(node) {
		return MainSort.lists.get(node);
	}

	// Rien en vol : l'ordre affiché est celui que le serveur tient.
	static start(node) {

		const state = MainSort.getState(node);

		state.dragging = true;

		if(state.pending === 0) {
			state.saved = MainSort.getOrder(node);
		}

	}

	static save(node) {

		const state = MainSort.getState(node);
		const order = MainSort.getOrder(node);

		const body = {
			positions: JSON.stringify(order.map(id => parseInt(id)))
		};

		Array.from(node.attributes)
			.filter(attribute => attribute.name.startsWith('post-'))
			.forEach(attribute => body[attribute.name.substring(5)] = attribute.value);

		MainSort.renumber(node.closest('[data-sort-numbering]') ?? node);

		state.pending++;

		// Sans contexte : un refus sort en bandeau, aucun rang ne prend form-error.
		const send = () => new Ajax.Query()
			.url(node.dataset.sortUrl)
			.body(body)
			.fetch()
			.then(json => Ajax.Instruction.isRefused(json) === false, () => false);

		state.queue = state.queue
			.then(send)
			.then(accepted => {

				if(accepted) {
					state.saved = order;
				}

				state.pending--;

				MainSort.settle(node);

			});

	}

	/**
	 * À la dernière réponse, et jamais sous le doigt, la liste reprend l'ordre enregistré s'il
	 * diffère. Les rangs se posent devant ce qui suit le dernier d'entre eux, et non en fin de
	 * liste : une ligne qui finit la liste sans être rangée y reste.
	 */
	static settle(node) {

		const state = MainSort.getState(node);

		if(state.pending > 0 || state.dragging || state.saved === null || node.isConnected === false) {
			return;
		}

		const rows = MainSort.getRows(node);

		if(rows.map(row => row.dataset.sortId).join() === state.saved.join()) {
			return;
		}

		const after = rows[rows.length - 1].nextElementSibling;

		state.saved
			.map(id => rows.find(row => row.dataset.sortId === id))
			.filter(row => row !== undefined)
			.forEach(row => node.insertBefore(row, after));

		MainSort.renumber(node.closest('[data-sort-numbering]') ?? node);

	}

	/**
	 * Chaque sorte de `data-sort-number` se compte à part, dans l'ordre du document : les modules et
	 * les leçons d'une formation, numérotées sur toute la formation, se renumérotent ensemble.
	 */
	static renumber(root) {

		const numbers = {};

		root.qsa('[data-sort-number]', item => {

			const kind = item.dataset.sortNumber;

			numbers[kind] = (numbers[kind] ?? 0) + 1;
			item.textContent = numbers[kind];

		});

	}

	// Les enfants directs seuls : une tête de table ou la liste d'un rang ne partent pas.
	static getRows(node) {
		return Array.from(node.children).filter(child => child.dataset.sortId !== undefined);
	}

	static getOrder(node) {
		return MainSort.getRows(node).map(row => row.dataset.sortId);
	}

}
