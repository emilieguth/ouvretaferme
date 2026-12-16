/*
 * La poignée d'un élément qu'on range en glissant (`\main\DesignUi::getDragHandle()`), au clavier : la flèche du
 * haut monte son élément d'un rang, celle du bas le descend, dans la liste qui le porte, et le dépôt
 * s'enregistre comme celui de la souris.
 *
 * Sortable n'a pas de clavier. L'écouteur rejoue donc sur le Sortable de la liste, quel que soit le script qui l'a
 * créé, ce que la bibliothèque fait d'un glisser d'un rang : `onMove` peut refuser la place, puis `onStart`,
 * l'élément déplacé, `onChange` et `onEnd`, avec les champs de ses événements que les listes du produit lisent.
 * `onChoose` et `onUnchoose` ne partent pas : ils préparent la copie qui suit le pointeur, que le clavier ne
 * montre pas. La liste de la poignée est la plus proche qui la reconnaît, sa poignée (`handle`) et son élément
 * (`draggable`) compris : dans un plan à deux niveaux, la poignée d'une sous-étape ne range que sa liste, et
 * changer de niveau reste au glisser.
 *
 * Une liste dont la réponse rend le balisage de nouveau emporte la poignée tenue : elle retient de quoi la retrouver,
 * et la rend au clavier par `restore()` une fois le nouveau rendu posé.
 */
class MainDragHandle {

	static getSortable(handle) {

		for(let list = handle.parentElement; list !== null; list = list.parentElement) {

			const sortable = Sortable.get(list);

			if(sortable === undefined || sortable === null) {
				continue;
			}

			const item = MainDragHandle.getItem(list, handle);
			const options = sortable.options;

			if(
				options.disabled !== true &&
				item.matches(MainDragHandle.getDraggable(options)) &&
				(options.handle === undefined || options.handle === null || item.contains(handle.closest(options.handle)))
			) {
				return {list, item, options};
			}

		}

		return null;

	}

	// L'enfant de la liste qui contient la poignée.
	static getItem(list, handle) {

		let item = handle;

		while(item.parentElement !== list) {
			item = item.parentElement;
		}

		return item;

	}

	// `>` borne Sortable aux enfants directs de sa liste, que l'élément est déjà.
	static getDraggable(options) {
		return options.draggable.replace(/^>\s*/, '');
	}

	// Les rangs que la souris peut croiser : un élément masqué n'en est pas un.
	static getRows(list, options) {

		const draggable = MainDragHandle.getDraggable(options);

		return Array.from(list.children).filter(child => child.matches(draggable) && getComputedStyle(child).display !== 'none');

	}

	// Le rang de l'élément tel que Sortable le compte dans ses événements, un `template` mis à part.
	static getIndex(item, selector = null) {

		let index = 0;

		for(let sibling = item.previousElementSibling; sibling !== null; sibling = sibling.previousElementSibling) {

			if(sibling.nodeName.toUpperCase() !== 'TEMPLATE' && (selector === null || sibling.matches(selector))) {
				index++;
			}

		}

		return index;

	}

	static move(handle, step) {

		const found = MainDragHandle.getSortable(handle);

		if(found === null) {
			return false;
		}

		const {list, item, options} = found;
		const draggable = MainDragHandle.getDraggable(options);
		const rows = MainDragHandle.getRows(list, options);
		const related = rows[rows.indexOf(item) + step];

		// Au bout de la liste, la flèche ne fait rien, comme la souris lâchée à sa place.
		if(related === undefined) {
			return true;
		}

		if(
			typeof options.onMove === 'function' &&
			options.onMove({item, dragged: item, related, from: list, to: list, willInsertAfter: step > 0}) === false
		) {
			return true;
		}

		const event = {
			item,
			from: list,
			to: list,
			oldIndex: MainDragHandle.getIndex(item),
			oldDraggableIndex: MainDragHandle.getIndex(item, draggable)
		};

		options.onStart?.({...event});

		list.insertBefore(item, step < 0 ? related : related.nextElementSibling);

		// Retiré du document le temps de l'insérer, l'élément a perdu le focus.
		handle.focus();

		const placed = () => ({
			...event,
			newIndex: MainDragHandle.getIndex(item),
			newDraggableIndex: MainDragHandle.getIndex(item, draggable)
		});

		options.onChange?.(placed());
		options.onEnd?.(placed());

		return true;

	}

	/**
	 * La poignée qu'un nouveau rendu a remplacée reprend le focus, que la poignée retirée du document a laissé tomber
	 * sur `body`. Un focus posé ailleurs pendant l'envoi reste où l'utilisateur l'a mis.
	 */
	static restore(selector) {

		if(document.activeElement !== null && document.activeElement !== document.body) {
			return;
		}

		document.querySelector(selector)?.focus();

	}

}

// Une flèche avec une touche de modification reste au navigateur et au lecteur d'écran.
document.delegateEventListener('keydown', '.util-drag-handle', function(e) {

	if(
		(e.key !== 'ArrowUp' && e.key !== 'ArrowDown') ||
		e.altKey || e.ctrlKey || e.metaKey || e.shiftKey ||
		typeof Sortable === 'undefined'
	) {
		return;
	}

	if(MainDragHandle.move(this, e.key === 'ArrowUp' ? -1 : 1)) {
		e.preventDefault();
	}

});
