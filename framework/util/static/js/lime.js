function evalScope(node, script) {

	(function() {
		eval(script);
	}).call(node);

}

// `data-ajax-class` se lit dans le DOM, où un texte collé dans un éditeur peut en apporter un : seul un nom pointé
// passe. L'évaluation reste nécessaire, une classe déclarée par `class X` au premier niveau d'un script n'étant pas
// une propriété de window ; indirecte, elle ne voit rien de la portée de l'appelant.
function evalClass(name) {

	if(typeof name !== 'string' || /^[A-Za-z_$][\w$]*(\.[A-Za-z_$][\w$]*)*$/.test(name) === false) {
		throw 'Invalid class name: '+ name;
	}

	return (0, eval)(name);

}

function d(...arguments) {
	console.log(...arguments);
}

function dd(...arguments) {
	throw console.log(...arguments);
}

if('scrollRestoration' in history) { // what an amazing feature!
	history.scrollRestoration = 'manual';
}

// Un panneau défile sous sa propre barre, que la largeur du document ne retire pas : il porte donc la
// sienne, sans quoi un .stick-* y déborde de la largeur de cette barre sur un écran de bureau.
function calculateScreenWidth() {

	const nodes = [document.documentElement, ...document.querySelectorAll('.panel.open')];
	const widths = nodes.map(node => node.clientWidth);

	nodes.forEach((node, position) => setScreenWidth(node, widths[position]));

}

// La barre d'outils d'un navigateur de téléphone se replie au défilement et déclenche un resize de hauteur
// seule : réécrire la même valeur relancerait le calcul du style de toute la page à chaque fois.
function setScreenWidth(node, clientWidth) {

	const width = Math.max(320, clientWidth - 1) + 'px';

	if(node.style.getPropertyValue('--screen-width') !== width) {
		node.style.setProperty('--screen-width', width);
	}

}

// La largeur se relit quand le navigateur a fait sa mise en page, sans en forcer une : lue à la fin du chargement,
// elle la forçait sur une page entière. L'observateur voit aussi la barre de défilement qui apparait sans que la
// fenêtre change de taille. Toutes les largeurs se lisent avant qu'une seule s'écrive, l'écriture relançant le style.
const screenWidthObserver = new ResizeObserver(entries => {

	const nodes = entries.map(entry => entry.target).filter(node => {

		// Un panneau retiré se signale une dernière fois, à une largeur nulle
		if(node.isConnected === false) {
			screenWidthObserver.unobserve(node);
			return false;
		}

		// Un panneau ouvert masque la barre de la page et fige la page à cette largeur (lime.css) : la reprendre
		// la décalerait sous le voile. La page se relit à la fermeture, quand la barre revient. Le premier relevé peut
		// suivre une mise en page faite avant que l'analyse atteigne <body>.
		if(
			node === document.documentElement &&
			document.body !== null &&
			document.body.classList.contains('panel-open')
		) {
			return false;
		}

		return true;

	});

	const widths = nodes.map(node => node.clientWidth);

	nodes.forEach((node, position) => setScreenWidth(node, widths[position]));

});

// La hauteur de l'en-tête d'un panneau se pose sur le panneau, que reboot.css donne à --mainSticky : ce qui colle dans
// le panneau s'arrête sous son en-tête, collé lui aussi en haut de ce qui défile. Elle se mesure, un titre qui passe à
// la ligne la changeant. La bordure basse compte, l'en-tête la peint par-dessus ce qui défile.
const panelHeaderObserver = new ResizeObserver(entries => {

	// La taille vient de l'observateur, sans relire la mise en page, et au pixel près : offsetHeight l'arrondit, et une
	// tête collée à 69 px sous un en-tête de 69,3 laisserait passer ce qui défile.
	entries.forEach(entry => {

		const header = entry.target;

		if(header.isConnected === false) {
			panelHeaderObserver.unobserve(header);
			return;
		}

		const height = entry.borderBoxSize[0].blockSize + 'px';
		const panel = header.closest('.panel');

		if(panel.style.getPropertyValue('--panel-header-height') !== height) {
			panel.style.setProperty('--panel-header-height', height);
		}

	});

});

// Relevée tout de suite, sur une page encore vide, pour que le premier rendu ait déjà une largeur
calculateScreenWidth();

screenWidthObserver.observe(document.documentElement);

document.addEventListener("keydown", e => {

    if(e.key === 'Backspace' && e.target.matches('input, textarea, [contenteditable="true"]') === false) {
        e.preventDefault();
    }

});

document.addEventListener('DOMContentLoaded', () => {

	/**
	 * Save touch state
	 */
	document.body.dataset.touch = isTouch() ? 'yes' : 'no';

	Lime.History.init();
	Lime.Scroll.init();

	document.body.parseRender();

});

function isTouch() {
	return ("ontouchstart" in window);
}

/**
 * Load browser information
 */
let browser = {

	get: function() {

		return browser.isOpera ? 'Opera' :
			browser.isFirefox ? 'Firefox' :
				browser.isSafari ? 'Safari' :
					browser.isChrome ? 'Chrome' :
						browser.isIE ? 'IE' :
							browser.isEdge ? 'Edge' :
								browser.isBlink ? 'Blink' :
									'';
	}

};

// Opera 8.0+
browser.isOpera = (!!window.opr && !!opr.addons) || !!window.opera || navigator.userAgent.indexOf(' OPR/') >= 0;

// Firefox 1.0+
browser.isFirefox = navigator.userAgent.indexOf("Firefox") !== -1;

// Safari 3.0+ "[object HTMLElementConstructor]"
browser.isSafari = /constructor/i.test(window.HTMLElement) || (function (p) { return p.toString() === "[object SafariRemoteNotification]"; })(!window['safari'] || (typeof safari !== 'undefined' && window['safari'].pushNotification));

// Internet Explorer 6-11
browser.isIE = /*@cc_on!@*/false || !!document.documentMode;

// Edge 20+
browser.isEdge = !browser.isIE && !!window.StyleMedia;

// Chrome 1 - 79
browser.isChrome = !!window.chrome && (!!window.chrome.webstore || !!window.chrome.runtime);

// Blink engine detection
browser.isBlink = (browser.isChrome || browser.isOpera) && !!window.CS;

/**
 * Convert current rem unit in pixels
 */
function rem() {
	return parseFloat(getComputedStyle(document.documentElement).fontSize);
}

// L'espace insécable devant le symbole, comme \util\TextUi::money() : « € » ne passe jamais seul à la ligne
function money(value, precision = 2) {
	return formatNumber(value, precision) +'\u00a0€';
}

// Comme \util\TextUi::number() : Intl groupe les milliers et arrondit au plus loin de zéro, visibleThousands() met
// l'insécable que le serveur écrit
function formatNumber(value, precision = 2) {

	// Un nombre nul une fois arrondi s'écrit sans signe, comme dans \util\TextUi::money() : signDisplay ne le fait qu'à
	// partir de Firefox 116
	const number = (Math.round(Math.abs(value) * Math.pow(10, precision)) === 0) ? 0 : value;

	return visibleThousands(new Intl.NumberFormat('fr-FR', {minimumFractionDigits: precision, maximumFractionDigits: precision}).format(number));

}

function round(value, precision = 2) {

	const multiplier = Math.pow(10, precision);

	return Math.round(value * multiplier) / multiplier;

}

function calculateVatFromIncluding(amount, vatRate) {

	return Math.round((amount / (1 + vatRate / 100)) * (vatRate / 100) * 100) / 100;

}

function calculateExcludingFromIncluding(amount, vatRate) {

	return Math.round((amount - calculateVatFromIncluding(amount, vatRate)) * 100) / 100;

}

function doCopy(target) {

	// Un clic pendant que la coche est posée n'a rien de plus à copier
	if(target.dataset.copied !== undefined) {
		return;
	}

	const fromElement = qs(target.dataset.copySelector);

	// Le texte et non le balisage : un montant porte des &nbsp;, une adresse des &amp;
	navigator.clipboard.writeText(fromElement.textContent).then(() => {

		// La pastille dit le message deux secondes, autant que la coche, pour ne pas cacher plus longtemps que la
		// confirmation ce qu'elle recouvre. Elle remplace celle d'une copie précédente. Un bouton réduit à son icône n'a
		// pas de message, la coche lui suffit
		if(target.dataset.message !== '') {
			Lime.Alert.showToast({message: target.dataset.message.encode(), key: 'copy', duration: 2000});
		}

		// Seule l'icône du presse-papiers devient la coche, donc le libellé et la largeur restent. Une entrée de menu se
		// referme avec le clic, et un élément sans icône ne change pas : le code d'une invitation, qui est le texte copié
		// lui-même, reste lisible. Un second clic avant la coche ne trouve plus l'icône
		const icon = target.querySelector(':scope > .asset-icon-clipboard');

		if(target.closest('.dropdown-list') !== null || icon === null) {
			return;
		}

		target.dataset.copied = target.innerHTML;
		icon.outerHTML = Lime.Asset.icon('check-lg');

		setTimeout(() => {
			target.innerHTML = target.dataset.copied;
			delete target.dataset.copied;
		}, 2000);

	});

}

// En capture sur window, le premier nœud traversé : un délégué qui coupe la propagation (data-ajax, data-get, data-href, un
// data-confirm refusé) ne retient pas la copie, que le presse-papiers n'accepte que dans le geste. Elle part donc avant la
// confirmation et l'envoi du même clic
window.addEventListener('click', e => {

	if((e.target instanceof Element) === false) {
		return;
	}

	const target = e.target.closest('[data-copy-selector]');

	if(target !== null && isUnderEditable(target) === false) {
		doCopy(target);
	}

}, true);

function parseBool(value) {

	switch(typeof value) {

		case 'boolean' :
			return value;

		case 'number' :
			return (value > 0 || value < 0);

		case 'string' :
			return (value !== '' && value !== '0');

		default :
			return true;

	}
}

/**
 * Shortcut for document.qs()
 *
 * @return Element
 */
function qs(selector, found, empty) {
	return document.qs(selector, found, empty);
}

/**
 * Shortcut for querySelector()
 *
 * @return Element
 */
Node.prototype.qs = function(selector, found, empty) {

	const node = this.querySelector(selector);

	if(node !== null) {
		if(found) {
			found.call(this, node);
		}
	} else {
		if(empty) {
			empty.call(this);
		}
	}

	return node;

}

/**
 * Shortcut for document.qsa()
 *
 * @return Element
 */
function qsa(selector, each, empty) {
	return document.qsa(selector, each, empty);
}

/**
 * Shortcut for querySelectorAll()
 *
 * @return NodeList
 */
Node.prototype.qsa = function(selector, each, empty) {

	let nodes = this.querySelectorAll(selector);

	if(nodes.length > 0) {
		if(each) {
			nodes.forEach(each);
		}
	} else {
		if(empty) {
			empty.call(this);
		}
	}

	return nodes;

}

/**
 * Shortcut for document.ref()
 *
 * @return Element
 */
function ref(ref, each, empty, cssSelector) {
	return document.ref(ref, each, empty, cssSelector);
}

/**
 * Lookup for a ref
 *
 * @return NodeList
 */
Node.prototype.ref = function(ref, each, empty, cssSelector) {

	if(cssSelector === undefined) {
		cssSelector = '~=';
	}

	if(['~=', '=', '^=', '$=', '|=', '*='].includes(cssSelector) === false) {
		throw 'Invalid selector';
	}

	return this.qsa('[data-ref'+ cssSelector +'"'+ ref +'"]', each, empty);

}

Node.prototype.renameNode = function(newName) {

    const newNode = this.ownerDocument.createElement(newName);
    Array.from(this.attributes).forEach(attribute => newNode.setAttribute(attribute.localName, attribute.value));
    Array.from(this.childNodes).forEach(childNode => newNode.appendChild(childNode));

    this.parentElement.insertBefore(newNode, this);
    this.parentElement.removeChild(this);

    return newNode;

}

/**
 * Search for first parent node that matches the given selector
 */
Element.prototype.firstParent = function(selector) {

	let currentNode = this;

	while((currentNode = currentNode.parentNode) && currentNode !== document) {

		if(currentNode.matches(selector)) {
			return currentNode;
		}

	}

	return null;

};

/**
 * Search for siblings node that matches the given selector
 */
Element.prototype.firstPreviousSiblingMatches = function(selector) {

	let currentNode = this;

	while(currentNode = currentNode.previousElementSibling) {

		if(currentNode.matches(selector)) {
			return currentNode;
		}

	}

	return null;

};

Element.prototype.firstNextSiblingMatches = function(selector) {

	let currentNode = this;

	while(currentNode = currentNode.nextElementSibling) {

		if(currentNode.matches(selector)) {
			return currentNode;
		}

	}

	return null;

};

Element.prototype.parseScripts = function() {

	if(this.tagName === 'SCRIPT') {
		evalScope(document.body, this.innerHTML);
		return;
	}

	const scripts = this.getElementsByTagName('script');
	let currentLength = scripts.length;

	for(let i = 0; i < currentLength; i++) {

		evalScope(document.body, scripts[i].innerHTML);

		const newLength = scripts.length;

		if(newLength !== currentLength) {
			i = i + newLength - currentLength;
			currentLength = newLength;
		}

	}

};

Element.prototype.parseRender = function() {

	Lime.Scroll.restore(this);
	Lime.Tab.reveal(this.qsa('.tabs-item > .tab-item.selected, .util-filter-options-column > .util-filter-option.is-selected, .util-deck-tabs > .util-deck-tab.is-selected'));

	const render = (node) => {
		if(node.hasAttribute('data-render-timeout')) {
			setTimeout(() => evalScope(node, node.getAttribute('onrender')), parseInt(node.dataset.renderTimeout));
		} else {
			evalScope(node, node.getAttribute('onrender'));
		}
	};

	if(this.hasAttribute('onrender')) {
		render(this);
	}

	this.qsa('[onrender]', function(node) {
		render(node);
	});

	// Après les `onrender`, où `Lime.Tab.restore()` choisit l'onglet que le menu nomme. L'enveloppe `.tabs-h-fold`
	// qui contient le nœud ne se mesure de nouveau que si le nœud est elle-même, sa rangée d'onglets ou y vit : un
	// panneau rendu ne change pas la rangée, et chaque mesure force la mise en page de toute la page, une fois par
	// nœud qu'une réponse rend. La rangée signale seule ses changements de taille à `Lime.TabFold.observer`.
	const tabFold = this.closest('.tabs-h-fold');
	const tabFoldRow = tabFold?.querySelector(':scope > .tabs-item') ?? null;
	const tabFoldOwn = (tabFold !== null && (tabFold === this || tabFoldRow?.contains(this) === true));
	Lime.TabFold.refresh([tabFoldOwn ? tabFold : null, ...this.querySelectorAll('.tabs-h-fold')].filter(wrapper => wrapper !== null));
	Lime.FilterFold.refresh([this.closest('.util-filter-options-fold'), ...this.querySelectorAll('.util-filter-options-fold')].filter(row => row !== null));

	// Les rangées de tête qui défilent sous 768 px, nommées comme dans la feuille (`component.css`).
	const tabCutSelector = '.tabs-page > .tabs-page-head > .tabs-item, .util-masthead .util-masthead-tabs > div.tabs-item';
	Lime.TabCut.refresh([this.closest(tabCutSelector), ...this.querySelectorAll(tabCutSelector)].filter(row => row !== null));

};

Element.prototype.display = function(displayed) {
	if(displayed) {
		this.removeHide();
	} else {
		this.hide();
	}
}

Element.prototype.hide = function() {
	this.classList.add('hide');
}

Element.prototype.removeHide = function() {
	this.classList.remove('hide');
}

Element.prototype.toggle = function() {
	if(this.classList.contains('hide')) {
		this.removeHide();
		return 'removeHide';
	} else {
		this.hide();
		return 'hide';
	}
}

Element.prototype.toggleClass = function(className) {
	if(this.classList.contains(className)) {
		this.classList.remove(className);
	} else {
		this.classList.add(className);
	}
}

Element.prototype.toggleSwitch = function() {
	this.classList.toggle('field-switch-off');
	this.classList.toggle('field-switch-on');
}

Element.prototype.switchOn = function() {
	this.classList.remove('field-switch-off');
	this.classList.add('field-switch-on');
}

Element.prototype.switchOff = function() {
	this.classList.add('field-switch-off');
	this.classList.remove('field-switch-on');
}

Element.prototype.slideUp = function(options = {}) {

	const duration = options.duration || 0.5;
	const done = options.done || function() {};

	this.style.overflowY = 'hidden';
	this.style.maxHeight = this.offsetHeight +'px';
	this.style.transition = 'all '+ duration +'s';

	setTimeout(() => this.style.maxHeight = '0px', 10);
	setTimeout(() => done.call(this), 10 + duration * 1000);

};

Element.prototype.slideDown = function(options = {}) {

	const duration = options.duration || 0.5;
	const done = options.done || function() {};

	this.style.transition = 'all '+ duration +'s';
	this.style.removeProperty('overflow-y');

	setTimeout(() => this.style.maxHeight = 'inherit', 10);
	setTimeout(() => done.call(this), 10 + duration * 1000);

};

Element.prototype.fadeOut = function(options = {}) {

	const duration = options.duration || 0.5;
	const done = options.done || function() {};

	this.style.pointerEvents = 'none';
	this.style.transition = 'all '+ duration +'s';

	setTimeout(() => this.style.opacity = 0, 10);
	setTimeout(() => done.call(this), 10 + duration * 1000);

};

Element.prototype.fadeIn = function(options = {}) {

	const duration = options.duration || 0.5;
	const done = options.done || function() {};

	this.style.pointerEvents = 'initial';
	this.style.transition = 'all '+ duration +'s';

	setTimeout(() => this.style.opacity = 1, 10);
	setTimeout(() => done.call(this), 10 + duration * 1000);

};

Element.prototype.isVisible = function() {
	return (this.offsetWidth > 0 || this.offsetHeight > 0);
};

Element.prototype.isHidden = function() {
	return !this.isVisible();
};

Element.prototype.renderInner = function(html) {

	this.innerHTML = html;

	this.childNodes.forEach(node => {
		if(node instanceof Element) {
			node.parseScripts();
			node.parseRender();
		}
	});

}

Element.prototype.renderOuter = function(html) {

	const document = new DOMParser().parseFromString(html, 'text/html');
	const body = document.body;

	if(
		document.head.childNodes.length > 0 ||
		body.childNodes.length > 1
	) {
		throw "HTML must be formed of only a root node";
	}

	const node = body.firstChild;

	if(node === null) {
		this.remove();
	} else {
		this.parentNode.replaceChild(node, this);

		if(node instanceof Element) {
			node.parseScripts();
			node.parseRender();
		}
	}

	return node;

}

Element.prototype.renderAdjacentHTML = function(where, html) {

	if(html === '') {
		return;
	}

	const template = document.createElement('template');
	template.innerHTML = html.trimStart();

	if(template.content.childNodes.length > 1) {
		throw "HTML must be formed of only a root node";
	}

	const node = template.content.firstChild;

	if(node instanceof Text) {
		this.insertAdjacentText(where, node.data);
	} else {
		this.insertAdjacentElement(where, node);
		node.parseScripts();
		node.parseRender();
	}

}

/**
 * Get all post-* attributes as an object key=>value
 *
 * @returns Object
 */
Element.prototype.post = function(formData) {

	if(formData === undefined) {
		formData = new URLSearchParams();
	}

	for(let i = 0; i < this.attributes.length; i++) {

		let attribute = this.attributes.item(i);

		if(attribute.name.indexOf('post-') === 0) {

			let key = attribute.name.substring(5).replace(/\-([a-z])/gi, function(match, letter) {
				return letter.toUpperCase();
			});

			formData.set(key, attribute.value);
		}

	};

	return formData;

};

Element.prototype.form = function() {

	// Un contrôle collé dans un éditeur n'est pas un champ du formulaire, et son nom écraserait celui du vrai champ
	// côté serveur : désactivé le temps de la lecture, FormData l'écarte comme tout contrôle désactivé. La valeur de
	// l'éditeur part, elle, par `data-name` ci-dessous.
	const pasted = Array.from(this.elements ?? []).filter(node => node.name !== '' && node.disabled === false && isUnderEditable(node));

	pasted.forEach(node => node.disabled = true);

	let data;

	try {
		data = new FormData(this);
	} finally {
		pasted.forEach(node => node.disabled = false);
	}

	this.qsa('.editor', node => {

		// Un éditeur émule un champ : dans un fieldset désactivé, il ne poste pas,
		// comme les vrais contrôles que FormData exclut nativement.
		if(node.closest('fieldset[disabled]') !== null) {
			return;
		}

		// Can't save if loaded
		if(node.querySelectorAll('[data-type="progress"]').length > 0) {
			throw node.getAttribute('data-progress');
		}

		data.set(
			node.getAttribute('data-name'),
			Editor.getHtml('#'+ node.id)
		);

		Editor.resetInstance('#'+ node.id);

	});

	return data;

};

Array.prototype.unique = function() {
	return [...new Set(this)];
}

NodeList.prototype.filter = function(selector) {

	let newList = [];

	this.forEach(node => {
		if(node.matches(selector)) {
			newList.push(node);
		}
	});

	return newList;

};

/**
 * Create a delegated event listener
 */
Node.prototype.delegateEventListener = function(type, selector, listener, options) {

	options = options || {capture: true};

	const delegateTarget = (e) => {

		const target = e.target;

		if(target !== document && target.matches(selector)) {
			e.delegateTarget = target;
			listener.call(target, e);
		}

	}

	const delegateTargetAndParents = (e) => {

		for(let target = e.target; target && target != this; target = target.parentNode) {

			if(target.matches(selector)) {
				e.delegateTarget = target;
				listener.call(target, e);
			}

		}

	}

	if(type === 'mouseenter' || type === 'mouseleave' || type === 'mouseover' || type === 'mouseout') {
		return this.addEventListener(type, delegateTarget, options);
	} else {
		return this.addEventListener(type, delegateTargetAndParents, options);
	}

};

/**
 * Un éditeur garde ce qu'on y colle, attributs compris, et un fragment pris sur une autre page peut porter ceux que
 * lisent les gestes délégués. Un clic sur ce fragment agirait sous la session de qui l'a collé : sous un éditeur, ou
 * dans la liste d'un menu ouvert depuis un éditeur (`Lime.Dropdown.open()` la déplace dans `body` et la marque), ces
 * gestes ne partent pas. Sont fermés `data-ajax`, `data-get`, `data-href`, `a[href]`, `data-alert` (lime.js et
 * ajax.js), la copie de `data-copy-selector` (lime.js), `data-ajax-form` et `data-ajax-submit` (form.js), les contrôles
 * nommés que lit `form()`, l'attente d'un bouton (`startWaiter()`), l'agrandi (`data-zoom`, zoom.js) et les gestes du
 * panneau de média (editor.js). Un menu (`data-dropdown`) dont le bouton est sous un éditeur ne s'ouvre que sur une
 * liste de cet éditeur, marquée à l'ouverture. Restent ouverts les gestes de l'éditeur lui-même et `data-confirm`, qui
 * ne fait que demander.
 */
function isUnderEditable(node) {
	return node.closest('[contenteditable="true"], [data-dropdown-editable]') !== null;
}

/**
 * Event dispatched on a new page
 */
Document.prototype.ready = function(listener) {
	if(document.readyState === 'interactive' || document.readyState === 'complete') {
		listener();
	} else {
		this.addEventListener("DOMContentLoaded", listener, {once: true});
	}
};

function startWaiter(target) {

	// `data-waiter` s'écrit en HTML, et un bouton collé dans un éditeur choisirait le sien
	if(
		!target ||
		!target.dataset ||
		target.dataset.waiter === undefined ||
		isUnderEditable(target)
	) {
		return () => {

		};
	}

	let original = null;

	if(target.dataset.waiter !== '') {
		original = target.innerHTML;
		target.innerHTML = target.dataset.waiter;
	}

	target.matches('[type="submit"]') ?
		target.classList.add('disabled') :
		target.classList.add('click-waiting');

	if(target.dataset.waiterTimeout) {
		setTimeout(() => target?.classList.remove('click-waiting'), parseInt(target.dataset.waiterTimeout) * 1000);
	}

	return () => {

		if(original !== null) {
			target.innerHTML = original;
		}

		target.matches('[type="submit"]') ?
			target.classList.remove('disabled') :
			target.classList.remove('click-waiting');


	};

}

document.delegateEventListener('click', '[data-confirm]', function(e) {

	if(confirm(this.getAttribute('data-confirm')) === false) {

		e.preventDefault();
		e.stopImmediatePropagation();

	}

});

document.delegateEventListener('click', '[data-alert]', function(e) {

	if(isUnderEditable(this)) {
		return;
	}

	Lime.Alert.showStaticError(this.dataset.alert);

});

URLSearchParams.prototype.importObject = function(start) {

	const browse = (object, prefix) => {

		Object.entries(object).forEach(([key, value]) => {
			const newKey = prefix + (prefix === '' ? key : '['+ key +']');
			if(value instanceof Object) {
				browse(value, newKey)
			} else {
				this.append(newKey, value);
			}
		});

	}
	browse(start, '');

}

/*
 * Object handling
 * Object.prototype.... causes too much problems
 */
function objectMerge(...arguments) {

	// create a new object
	let target = {};

	// deep merge the object into the target object
	const merger = (obj) => {
		for (let prop in obj) {
			if (obj.hasOwnProperty(prop)) {
				if (Object.prototype.toString.call(obj[prop]) === '[object Object]') {
					// if the property is a nested object
					target[prop] = objectMerge(target[prop], obj[prop]);
				} else {
					// for regular property
					target[prop] = obj[prop];
				}
			}
		}
	};

	// iterate through all objects and
	// deep merge them with target
	for (let i = 0; i < arguments.length; i++) {
		merger(arguments[i]);
	}

	return target;
};

/*
 * String handling
 */

String.prototype.encode = function() {

	const map = {
		'&': '&amp;',
		'<': '&lt;',
		'>': '&gt;',
		'"': '&quot;',
		"'": '&#039;'
	};

	return this.replace(/[&<>"']/g, function(m) {
		return map[m];
	});

}

String.prototype.attr = function(value) {
	let encodedValue = value;
	if(typeof value === 'string') {
		encodedValue = value.encode();
	}
	return this +'="'+ encodedValue +'"';
}

String.prototype.toFqn = function() {

	// NFD ne décompose pas une ligature, que la suite effacerait : « Œufs » donnerait « ufs ».
	return this
		.replace(/[œŒ]/g, 'oe')
		.replace(/[æÆ]/g, 'ae')
		.normalize("NFD")
		.replace(/\p{Diacritic}/gu, '')
		.replace(/\s+/g, '-')
		.toLowerCase()
		.replace(/[^a-z0-9]+/g, '-')
		.replace(/^\-+|\-+$/g, '');

}

String.prototype.removeArgument = function(name) {

	let location = this;

	const regex = new RegExp('([\&\?])'+ name.replace('[', '\\[').replace(']', '\\]') +'(=[a-z0-9_/,\.\%\:\\-\\\\+\{\}]*)*[&]?', 'gi');
	location = location.replace(regex, '$1');
	location = location.replace('?&', '?');
	location = location.replace('&&', '&');

	if(
		location.charAt(location.length - 1) === '?' ||
		location.charAt(location.length - 1) === '&'
	) {
		location = location.substring(0, location.length - 1);
	}

	return location;

};

String.prototype.setArgument = function(name, value) {

	let location = this;

	const regex = new RegExp('([\&\?])'+ name +'(=[^\&]*|$|\&)', 'i');

	const newArgument = (typeof value !== 'undefined') ? name +'='+ encodeURIComponent(value) : name;

	if(location.match(regex)) {
		location = location.replace(regex, '$1'+ newArgument);
	} else {
		location = location + (location .indexOf('?') === -1 ? '?' : '&') + newArgument;
	}

	return location;

};

/*
 * History handling
 */
history.removeArgument = function(name, state) {

	const location = document.location.href.removeArgument(name);

	if(document.location.href === document.body.dataset.context) {
		document.body.dataset.context = location;
	}

	if(state === false) {
		Lime.History.pushState(location);
	} else {
		Lime.History.replaceState(location);
	}

}

history.updateArgument = function(name, value, state) {

	const location = document.location.href.setArgument(name, value);

	if(document.location.href === document.body.dataset.context) {
		document.body.dataset.context = location;
	}

	if(state === 'push') {
		Lime.History.pushState(location);
	} else {
		Lime.History.replaceState(location);
	}

	return location;

}

let isMouseDown = false;

document.addEventListener('mousedown', function() {
	isMouseDown = true;
})

document.addEventListener('mouseup', function() {
	isMouseDown = false;
});

let isTouchDown = false;

document.addEventListener('touchstart', function() {
	isTouchDown = true;
})

document.addEventListener('touchend', function() {
	isTouchDown = false;
});

const Lime = {

	counter: 1,
	zIndex: 1100,

	getZIndex: function() {
		Lime.zIndex += 10;
		return Lime.zIndex;
	}

};

Lime.Pagination = class {

	static form(url, target, ajaxClass) {

		url = url.replace('{page}', parseInt(target.qs('[name="page"]').value) - 1);

		if(ajaxClass) {

			new (evalClass(ajaxClass))(target)
				.url(url)
				.method('get')
				.fetch();

		} else {

			new Ajax.Navigation()
				.url(url)
				.fetch();

		}

	}

}

Lime.Alert = class {

	static showStaticErrors(errors) {

		let message = Lime.Alert.getInlineErrors(errors);

		if(message !== '') {
			Lime.Alert.showStaticError(message);
		}

	};

	static getInlineErrors(errors) {

		let messages = [];

		errors.forEach(([, message]) => {

			if(message !== null) {
				messages[messages.length] = message;
			}

		});

		switch(messages.length) {

			case 0 :
				return '';

			case 1 :
				return messages[0];

			default :

				let h = '<ul>';

				messages.forEach(message => {
					h += '<li>'+ message +'</li>';
				});

				h += '</ul>';

				return h;

		}

	};

	// Un bandeau d'erreur reste jusqu'à sa croix, une navigation, un rechargement de la page, la
	// fermeture d'un panneau ou une réponse lisible à une requête portée par la page entière : un
	// refus qui se ferme seul laisse croire que le geste n'a rien fait.
	static showStaticError(message) {

		if(message === '') {
			return false;
		}

		if(document.getElementById('alert-danger') === null) {
			document.body.insertAdjacentHTML('beforeend', '<div id="alert-danger" class="util-block-danger util-block-sticked form-error-block"></div>');
		}

		document.getElementById('alert-danger').innerHTML = message + '<a onclick="Lime.Alert.hideStaticErrors()" class="util-block-close">'+ Lime.Asset.icon('x-circle') +'</a>';
		document.getElementById('alert-danger').style.display = 'block';

		setTimeout(() => history.removeArgument('error'), 2500);

	};

	static hideStaticErrors() {
		this.hideStaticBox('#alert-danger');
	};

	// Un seul succès à la fois : le délai d'un succès remplacé ne retire pas celui qui le remplace.
	static successTimeout = null;

	static showStaticSuccess(message) {

		if(message === '') {
			return false;
		}

		if(document.getElementById('alert-success') === null) {
			document.body.insertAdjacentHTML('beforeend', '<div id="alert-success" class="util-block-success util-block-sticked"></div>');
		}

		document.getElementById('alert-success').innerHTML = message + '<a onclick="Lime.Alert.hideStaticSuccess()" class="util-block-close">'+ Lime.Asset.icon('x-circle') +'</a>';
		document.getElementById('alert-success').style.display = 'block';

		setTimeout(() => history.removeArgument('success'), 2500);
		clearTimeout(this.successTimeout);
		this.successTimeout = setTimeout(() => this.hideStaticSuccess(), 5000);

	};

	static hideStaticSuccess() {
		this.hideStaticBox('#alert-success');
	};

	/*
	 * `from` est un sélecteur : la pastille part du premier élément visible qu'il désigne. Il se mesure à
	 * l'appel, donc une instruction `toast` se pose avant celles qui remplacent ce qu'elle désigne.
	 * `undo` porte le libellé du lien et ses attributs, que le délégué de l'appelant traite. Au clic, la
	 * pastille se fige et reste en place : l'appelant la retire à la réponse (`hideToast()`), sa requête
	 * portant sur un lien encore dans le document. Un lien `data-ajax` n'a pas besoin de délégué, son
	 * délégué commun la retire (`ajax.js`).
	 * `key` fait remplacer par la nouvelle pastille celle qui porte la même clé, sauf une pastille figée,
	 * dont la requête attend encore sa réponse.
	 * `duration` vaut 6 s, et 10 s pour une pastille qui se défait : le temps de lire ce qui a été fait, puis
	 * d'aller au lien, au doigt sur un téléphone, où rien ne suspend le minuteur comme le survol de la souris.
	 */
	static showToast({message, detail = null, icon = null, undo = null, from = null, duration = null, key = null}) {

		duration ??= (undo === null) ? 6000 : 10000;

		const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
		const origin = (from === null || reduced) ? null : [...qsa(from)]
			.map(node => node.getBoundingClientRect())
			.find(rect => rect.width > 0 && rect.height > 0) ?? null;

		let stack = qs('body > .util-toast-stack');

		if(stack === null) {
			document.body.insertAdjacentHTML('beforeend', '<div class="util-toast-stack"></div>');
			stack = qs('body > .util-toast-stack');
		}

		const toast = document.createElement('div');
		toast.className = 'util-toast';

		let h = '';

		if(icon !== null) {
			// Un symbole de la bibliothèque d'icônes se teinte (`.util-toast-icon.asset-icon`), une vignette garde ses couleurs.
			const symbol = icon.includes('/bootstrap-icons-');
			h += '<svg class="'+ (symbol ? 'asset-icon ' : '') +'util-toast-icon"'+ (symbol ? ' fill="currentColor"' : '') +'><use xlink:href="'+ icon +'" href="'+ icon +'"></use></svg>';
		}

		h += '<span class="util-toast-text"><span>'+ message +'</span>'+ (detail === null ? '' : '<small>'+ detail +'</small>') +'</span>';

		toast.innerHTML = h;

		if(undo !== null) {

			const link = document.createElement('a');

			Object.entries(undo.attributes ?? {}).forEach(([name, value]) => link.setAttribute(name, value));
			link.textContent = undo.label;
			toast.append(link);

		}

		let focused = false;
		let replacing = false;

		if(key !== null) {

			toast.dataset.toastKey = key;

			const toastsReplaced = [...stack.children].filter(node => node.dataset.toastKey === key && node.toastHeld !== true);

			replacing = (toastsReplaced.length > 0);

			// La place d'arrivée se lit plus bas : les pastilles remplacées quittent le flux avant, sinon la
			// nouvelle sauterait à la fin de leur départ. Elles se fixent à l'écran, que la pile soit ancrée en
			// bas ou en haut, parce que le départ de l'une change la hauteur de la pile. Les mesures précèdent
			// les écritures, et se lisent sans la transformation d'une entrée ou d'un vol en cours, que
			// getBoundingClientRect() compterait sur la pastille et pas sur la pile.
			const stackBounds = stack.getBoundingClientRect();

			const replacedBoxes = toastsReplaced.map(node => ({
				left: stackBounds.left + node.offsetLeft,
				top: stackBounds.top + node.offsetTop,
				width: node.offsetWidth
			}));

			toastsReplaced.forEach((node, index) => {

				const box = replacedBoxes[index];

				focused ||= node.contains(document.activeElement);

				node.style.position = 'fixed';
				node.style.left = box.left +'px';
				node.style.top = box.top +'px';
				node.style.width = box.width +'px';
				node.style.pointerEvents = 'none';

				Lime.Alert.hideToast(node, false);

			});

		}

		stack.append(toast);

		let timer = null;

		if(reduced === false && undo !== null) {

			const bar = document.createElement('span');
			bar.className = 'util-toast-timer';
			toast.append(bar);

			timer = bar.animate([{transform: 'scaleX(1)'}, {transform: 'scaleX(0)'}], {duration, fill: 'forwards'});

		}

		// getBoundingClientRect() inclut la transformation d'une animation en cours : la place d'arrivée se lit avant d'animer la pastille.
		const target = toast.getBoundingClientRect();

		// Une pastille qui en remplace une autre apparaît sur place, sans vol ni grossissement : celle qui part y
		// reste le temps de son départ sans répondre au pointeur, et le doigt qui visait son lien doit tomber
		// d'emblée sur celui de la nouvelle.
		if(reduced || replacing) {
			toast.animate([{opacity: 0}, {opacity: 1}], {duration: 150, easing: 'ease-out'});
		} else if(origin !== null) {
			toast.animate([
				{transform: 'translate('+ (origin.left - target.left) +'px, '+ (origin.top - target.top) +'px)', opacity: 0.6},
				{transform: 'none', opacity: 1}
			], {duration: 450, easing: 'cubic-bezier(.3, .7, .3, 1)'});
		} else {
			toast.animate([{transform: 'scale(.6)', opacity: 0}, {transform: 'scale(1.04)', opacity: 1, offset: .6}, {transform: 'none', opacity: 1}], {duration: 320, easing: 'ease-out'});
		}

		let remaining = duration;
		let start = Date.now();
		let paused = 0;

		const pause = () => {
			if(paused++ === 0) {
				remaining -= Date.now() - start;
				timer?.pause();
			}
		};

		const resume = () => {
			if(--paused === 0) {
				start = Date.now();
				timer?.play();
			}
		};

		toast.addEventListener('mouseenter', pause);
		toast.addEventListener('mouseleave', resume);
		toast.addEventListener('focusin', pause);
		toast.addEventListener('focusout', resume);

		toast.qs('.util-toast-text + a')?.addEventListener('click', () => {
			pause();
			toast.toastHeld = true;
		});

		const watch = () => {

			if(toast.isConnected === false || toast.toastHeld === true) {
				return;
			}

			if(paused === 0 && Date.now() - start >= remaining) {
				Lime.Alert.hideToast(toast, true);
			} else {
				setTimeout(watch, 100);
			}

		};

		setTimeout(watch, 100);

		// Le focus clavier d'une pastille remplacée retomberait sur body : il passe au lien de celle qui la
		// remplace, une fois posés les écouteurs qui suspendent son minuteur pendant le focus.
		if(focused) {
			toast.qs('a')?.focus();
		}

		return toast;

	};

	static hideToast(toast, done) {

		if(toast.toastLeaving === true) {
			return;
		}

		toast.toastLeaving = true;

		const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;

		const leave = () => toast.animate(
			reduced ? [{opacity: 1}, {opacity: 0}] : [{opacity: 1, transform: 'none'}, {opacity: 0, transform: 'scale(.4)'}],
			{duration: reduced ? 150 : 260, easing: 'ease-in', fill: 'forwards'}
		).finished.then(() => toast.remove());

		if(done && reduced === false) {

			toast.classList.add('is-done');
			toast.innerHTML = Lime.Asset.icon('check-lg');
			toast.firstElementChild.classList.add('util-toast-icon');

			toast.animate([{transform: 'scale(1)'}, {transform: 'scale(1.15)', offset: .3}, {transform: 'scale(1)'}], {duration: 400, easing: 'ease-out'})
				.finished
				.then(() => new Promise(resolve => setTimeout(resolve, 500)))
				.then(leave);

		} else {
			leave();
		}

	};

	static hideStaticBox(id) {

		qs(id, node => {

			node.classList.add('util-block-remove');
			setTimeout(() => node.remove(), 500);

		});

	};

	static hideErrors(selector) {

		// Seuls tombent les blocs que la chaîne d'erreur a posés (`form-error-block`) : un écran peut montrer
		// lui-même un util-block-danger dans le formulaire qu'il envoie, et ce bloc ne revient qu'avec la page.
		selector.qsa('.form-error-block', node => node.remove());

		// Le refus marque aussi le nœud qu'il reçoit pour contexte (`showErrors()`), que `qsa()` ne parcourt pas : sans
		// cela, le bouton d'envoi d'un formulaire corrigé garde son liseré (`.form-error [type="submit"]`, form.css).
		selector.classList.remove('form-error', 'form-error-wrapper');

		selector.qsa('.form-error', node => node.classList.remove('form-error'));
		selector.qsa('.form-error-wrapper', node => node.classList.remove('form-error-wrapper'));
		selector.qsa('p.form-error-message', node => node.remove());

	};

	static showErrors(context, errors) {

		if(context !== null) {
			Lime.Alert.hideErrors(context);
		}

		if(
			typeof errors === 'undefined' ||
			errors.length === 0
		) {
			return;
		}

		let remainingErrors = [];

		errors.forEach(error => {

			let message, errorName, wrapper;

			[errorName, message, wrapper] = error;

			// No custom message
			if(errorName === message) {
				message = null;
			}

			// No wrapper specified
			if(wrapper === null) {

				// If the error is linked to a field, we take the first part of error name
				if(errorName.indexOf('.') !== -1) {
					wrapper = errorName.substring(0, errorName.indexOf('.'));
				}
				// This is a generic error (not linked to a field)
				else {
					wrapper = null;
				}

			}

			if(wrapper === null) {

				remainingErrors.push(error);

			} else {


				if(context !== null) {

					context.qsa('[data-wrapper~="'+ wrapper +'"]', node => {

						node.classList.add('form-error-wrapper');

						if(message !== null) {

							const messageHtml = '<p class="form-error-message">'+ message +'</p>';

							// Dans une rangée de FormUi::row(), le message passe sous le champ : sous le libellé, il ferait descendre
							// le champ en erreur, que ses voisins doivent garder aligné sur eux.
							if(node.matches('.form-group-row .form-group-nested')) {
								node.insertAdjacentHTML('beforeend', messageHtml);
							} else {
								node.qs('.form-control-label:first-child', nodeLabel => nodeLabel.insertAdjacentHTML('beforeend', messageHtml), () => node.insertAdjacentHTML('beforeend', messageHtml));
							}

						}


					}, () => {
						remainingErrors.push(error);
					});

				} else {
					remainingErrors.push(error);
				}

			}

		});

		if(remainingErrors.length > 0) {
			Lime.Alert.showStaticErrors(remainingErrors);
		}

		if(context !== null) {

			context.classList.add('form-error');

			// Sous 768 px, une rangée d'onglets défile au lieu de se replier, et l'onglet dont le panneau porte
			// l'erreur peut être hors de sa vue : le premier en faute, dans l'ordre de la rangée, y est ramené,
			// sans changer l'onglet ouvert. Les onglets se relèvent tous avant que `reveal()` ne mesure.
			const items = [];

			context.qsa('.tabs-h', wrapper => {

				const failed = new Set(Array.from(wrapper.querySelectorAll('.tab-panel'))
					.filter(panel => panel.closest('.tabs-h') === wrapper && panel.querySelector('.form-error-wrapper') !== null)
					.map(panel => panel.dataset.tab));

				const item = Array.from(wrapper.querySelectorAll(':scope > .tabs-item > .tab-item[data-tab]'))
					.find(item => failed.has(item.dataset.tab));

				if(item !== undefined) {
					items.push(item);
				}

			});

			Lime.Tab.reveal(items);

			Lime.Alert.revealError(context);

		}

	};

	/*
	 * Ramène dans la vue le premier champ en faute quand il est caché, au-dessus de la fenêtre, sous la tête ou sous
	 * le pied collé d'un panneau : envoyé depuis le pied, un formulaire semblerait sinon ne rien faire. Un champ déjà
	 * visible ne bouge pas, et celui d'un onglet fermé est laissé à `Lime.Tab.reveal()`.
	 */
	static revealError(context) {

		const node = context.querySelector('.form-error-wrapper');

		if(
			node === null ||
			node.offsetParent === null
		) {
			return;
		}

		let top = 0;
		let bottom = window.innerHeight;

		const panel = node.closest('.panel');

		if(panel !== null) {
			panel.qs('.panel-header', header => top = Math.max(top, header.getBoundingClientRect().bottom));
			panel.qs('.panel-footer:not(:empty)', footer => bottom = Math.min(bottom, footer.getBoundingClientRect().top));
		}

		const rect = node.getBoundingClientRect();

		if(
			rect.top < top ||
			rect.bottom > bottom
		) {
			node.scrollIntoView({block: 'center'});
		}

	};

}

/*
 * Ce que l'écran a dit d'un geste ne se lit plus sur l'écran suivant : une navigation retire le succès et les pastilles
 * posés avant elle. Une réponse qui enchaîne sur une navigation pose les siens une fois la page arrivée
 * (`renderRedirect()` d'ajax.js), et une pastille figée attend encore la réponse de son lien. Le succès qui part
 * quitte son id tout de suite : celui de la page d'arrivée, posé pendant son départ, s'écrirait sinon dedans.
 */
document.addEventListener('navigationStart', () => {

	clearTimeout(Lime.Alert.successTimeout);

	qs('#alert-success', node => {
		node.removeAttribute('id');
		node.classList.add('util-block-remove');
		setTimeout(() => node.remove(), 500);
	});

	qsa('body > .util-toast-stack > .util-toast', toast => {
		if(toast.toastHeld !== true) {
			Lime.Alert.hideToast(toast, false);
		}
	});

});

Lime.Panel = class {

	/*
	 * Create a panel on-the-fly
	 */
	static create(id, options) {

		if(document.getElementById(id) === null) {

			const attributes = options?.attributes || {};
			attributes.class = 'panel' + (attributes.class ? ' '+ attributes.class : '');

			let h = '';

			h += '<div class="panel" id="'+ id +'">';
				h += '<div class="panel-backdrop"></div>';
				h += options.dialogOpen ?? '<div class="panel-dialog">';
					h += '<div class="panel-header"></div>';
					h += '<div class="panel-body"></div>';
					h += '<div class="panel-footer"></div>';
				h += options.dialogClose ?? '</div>';
			h += '</div>';

			document.querySelector('body').insertAdjacentHTML('beforeend', h);

			const node = document.getElementById(id);

			if(options.url) {
				node.dataset.url = options.url;
			}

			Object.entries(attributes).forEach(([name, value]) => node.setAttribute(name, value));

		}

		return document.getElementById(id);

	};

	static render(data, button = null) {

		if(data.id === undefined) {
			throw 'data.id is missing';
		}

		const panelId = data.id;
		let panel;

		if(document.getElementById(panelId) === null) {

			panel = this.create(panelId, data);

			panel.dataset.new = 'true';

		} else {

			panel = document.getElementById(panelId);
			panel.classList.remove('closing');
			panel.classList.remove('closing-last');
			panel.dataset.new = 'false';

			this.dialog(panel, data);

			// Plusieurs constructions partagent un même id et chacune déclare sa largeur et son ancrage (new \Panel(width: …,
			// placement: …)) : ils se reprennent de celle qui arrive, et se retirent quand celle-ci n'en porte pas, pour ne
			// pas hériter de la précédente. Le reste des attributs n'est pas reposé, le client a pu le retoucher depuis la
			// création du nœud.
			for(const attribute of ['data-panel-width', 'data-panel-placement']) {

				const value = data.attributes?.[attribute] ?? null;

				if(value === null) {
					panel.removeAttribute(attribute);
				} else {
					panel.setAttribute(attribute, value);
				}

			}

		}

		// Affiche le panel en premier afin que les éléments affichés ultérieurement aient immédiatement une taille
		Lime.Panel.show(panel);
		Lime.Panel.paint(panel, data);

		if(Lime.Panel.anchor(panel, button) === false) {
			Lime.Panel.unanchor(panel);
		}

		return panel;

	};

	/*
	 * Un panneau déclaré bottom-end (new \Panel(placement: …), Instruction.php) s'ouvre sous l'élément qui a lancé la
	 * requête (le lien cliqué, le formulaire posté hors du panneau, le contexte d'un Ajax.Query), son bord droit sur
	 * celui de l'élément et 5 px plus bas, comme un menu en bottom-end (Lime.Stick, openAround()). Il est ramené dans la
	 * boîte de contenu du conteneur de la page qui porte cet élément. Lime.Stick n'est pas repris : il pose sa place en
	 * style en ligne, que la feuille du téléphone ne pourrait plus défaire, et borne à la fenêtre du navigateur. La
	 * place s'écrit ici en variables que seul le bureau lit (lime.css). Un panneau rendu de nouveau sans élément visible
	 * hors de lui, comme par un formulaire qu'il porte, garde son ancre ; rendu par un autre élément, il s'ancre sous
	 * celui-ci ; rendu sans placement, il perd son ancre. Sans élément ni ancre, il prend la place sans ancre que
	 * lime.css lui donne (Lime.Panel.unanchor()). Le redimensionnement rejoue la mesure.
	 */
	static anchor(panel, button) {

		if(panel.dataset.panelPlacement !== 'bottom-end') {

			if(panel.anchor !== undefined) {
				window.removeEventListener('resize', panel.anchor);
				delete panel.anchor;
				Lime.Panel.unanchor(panel);
			}

			return false;

		}

		const linked = (
			button instanceof Element &&
			button !== document.body &&
			button.getClientRects().length > 0 &&
			panel.contains(button) === false
		);

		if(linked === false) {

			if(panel.anchor === undefined) {
				return false;
			}

			panel.anchor();
			return true;

		}

		if(panel.anchor !== undefined) {
			window.removeEventListener('resize', panel.anchor);
		}

		panel.anchor = () => {

			// Un panneau retiré sans être fermé, par Lime.Panel.purge(), ne reçoit pas panelAfterClose.
			if(panel.isConnected === false) {
				window.removeEventListener('resize', panel.anchor);
				return;
			}

			// Un lien retiré de la page pendant que le panneau est ouvert ne se mesure plus : la fenêtre reprend sa place
			// sans ancre.
			if(button.isConnected === false) {
				Lime.Panel.unanchor(panel);
				return;
			}

			const dialog = panel.qs('.panel-backdrop').nextElementSibling;
			const container = button.closest('.container') ?? document.body;
			const containerStyle = window.getComputedStyle(container);

			const buttonBounds = button.getBoundingClientRect();
			const containerBounds = container.getBoundingClientRect();
			const dialogBounds = dialog.getBoundingClientRect();
			const dialogStyle = window.getComputedStyle(dialog);
			const origin = dialogBounds.left - parseFloat(dialogStyle.marginLeft);
			// La marge que lime.css garde au-dessus et au-dessous de la fenêtre (--space-xl), dont dessus et dessous
			// doivent laisser la place.
			const margin = parseFloat(dialogStyle.marginBottom);

			const containerLeft = containerBounds.left + parseFloat(containerStyle.paddingLeft);
			const containerRight = containerBounds.right - parseFloat(containerStyle.paddingRight);
			// Comme un menu (Lime.Stick), la fenêtre qui ne tient pas en bottom-end passe en bottom-start, son bord gauche
			// sur celui du lien, et celle qui ne tient pas sous le lien dans l'écran s'ouvre au-dessus quand la place y est.
			const right = Math.min(buttonBounds.right, containerRight);
			const left = (right - dialogBounds.width >= containerLeft) ?
				right - dialogBounds.width :
				Math.max(containerLeft, Math.min(buttonBounds.left, containerRight - dialogBounds.width));

			const below = buttonBounds.bottom + 5;
			const above = buttonBounds.top - 5 - dialogBounds.height;
			const top = (below + dialogBounds.height + margin > panel.clientHeight && above >= margin) ? above : below;

			panel.style.setProperty('--panel-left', (left - origin) +'px');
			panel.style.setProperty('--panel-top', top +'px');

		};

		panel.anchor();
		window.addEventListener('resize', panel.anchor);
		panel.addEventListener('panelAfterClose', () => window.removeEventListener('resize', panel.anchor), {once: true});

		return true;

	};

	/*
	 * Rend à la fenêtre sa place sans ancre, que lime.css lui donne au bureau, en retirant le haut et le bord gauche
	 * que Lime.Panel.anchor() a posés.
	 */
	static unanchor(panel) {

		panel.style.removeProperty('--panel-top');
		panel.style.removeProperty('--panel-left');

	};

	static dialog(panel, data) {

		const template = document.createElement('template');
		template.innerHTML = (data.dialogOpen ?? '<div class="panel-dialog">') + (data.dialogClose ?? '</div>');

		const dialogNew = template.content.firstElementChild;
		const dialog = panel.qs('.panel-backdrop').nextElementSibling;

		// Ajax.Query marque le formulaire envoyé (data-lock, action réécrite) : seul le changement de
		// balise dit que le serveur envoie une autre enveloppe
		if(dialog.tagName === dialogNew.tagName) {
			return;
		}

		dialogNew.append(...dialog.childNodes);
		dialog.replaceWith(dialogNew);

	};

	static paint(panel, data) {

		panel.dispatchEvent(new CustomEvent('panelBeforePaint'));

		const title = data.title || '';
		const back = data.back || null;
		const subTitle = data.subTitle || '';
		const body = data.body || '';
		const header = data.header || '';
		const footer = data.footer || '';

		Lime.Panel.header(panel, back, title, subTitle, header);
		Lime.Panel.body(panel, body);
		Lime.Panel.footer(panel, footer);

		panel.dispatchEvent(new CustomEvent('panelAfterPaint'));

	};

	static layer(panel, requestedWith) {

		switch(requestedWith) {

			case 'html' :
				panel.dataset.context = 'new';
				Lime.History.forceRefreshOnBack = true;
				break;

			case 'navigation' :

				panel.dataset.context = 'layer';
				Lime.History.pushLayer(panel, (history) => this.internalClose(panel, history), panel.dataset.url, document.location.href);

				break;

			case 'query' :
				break;

		}

	};

	static show(panel) {

		panel.dispatchEvent(new CustomEvent('panelBeforeShow'));

		Lime.Dropdown.purge('around');

		if(document.body.classList.contains('panel-open') === false) {
			document.body.classList.add('panel-open');
		}

		panel.classList.add('open');

		screenWidthObserver.observe(panel);
		// La bordure compte : au palier de 576 px, le padding de l'en-tête change sans que son contenu bouge.
		panel.qs('.panel-header', header => panelHeaderObserver.observe(header, {box: 'border-box'}));

		panel.style.zIndex = Lime.getZIndex();

		panel.dispatchEvent(new CustomEvent('panelAfterShow'));

	};

	static purge() {

		qsa('.panel', panel => panel.remove());
		document.body.classList.remove('panel-open');

	}

	static close(panel) {

		switch(panel.dataset.context) {

			case 'new' :
				Lime.History.forceRefreshOnBack = true;
				history.go(-1);
				break;

			case 'layer' :
				Lime.History.popLayer(panel);
				break;

			default :
				this.internalClose(panel);
				break;


		}

	};

	static closeLast() {

		const nodes = qsa('.panel.open:not(.closing)');

		if(nodes.length > 0) {

			const node = nodes[nodes.length - 1];
			this.close(node);

			return true;

		} else {
			return false;
		}

	};

	static closeEscape(e) {

		if(e.key !== 'Escape') {
			return;
		}

		const nodes = qsa('.panel.open:not(.closing)');

		if(
			nodes.length > 0 &&
			nodes[nodes.length - 1].dataset.close === 'never'
		) {
			return;
		}

		this.closeLast();

	};

	/*
	 * Un appui sur le voile d'un panneau (lime.css) le ferme comme la croix. Un panneau où une saisie est en cours ne
	 * se ferme que par sa croix ou par Échap : un appui à côté ne la perd pas.
	 */
	static closeBackdrop(panel) {

		if(
			panel.dataset.close === 'never' ||
			panel.classList.contains('closing') ||
			this.hasInput(panel)
		) {
			return false;
		}

		this.close(panel);

		return true;

	};

	/*
	 * Une saisie est en cours quand un champ ne porte plus la valeur que la page lui a donnée, ou quand un éditeur
	 * ne porte plus son contenu de départ (`Editor.isChanged()`). Un formulaire laissé tel qu'il s'est ouvert n'en est
	 * pas une, éditeur prérempli compris. Une zone éditable que l'éditeur n'a pas démarrée n'a pas de départ connu :
	 * le doute garde le panneau ouvert dès qu'elle contient du texte ou une image.
	 */
	static hasInput(panel) {

		const changed = [...panel.querySelectorAll('input, textarea, select')].some(field => {

			switch(field.type) {

				case 'checkbox' :
				case 'radio' :
					return field.checked !== field.defaultChecked;

				// Sans option marquée, la liste montre la première : c'est sa valeur de départ.
				case 'select-one' :
					return field.options.length > 0 && field.selectedIndex !== Math.max([...field.options].findIndex(option => option.defaultSelected), 0);

				case 'select-multiple' :
					return [...field.options].some(option => option.selected !== option.defaultSelected);

				case 'button' :
				case 'submit' :
				case 'reset' :
					return false;

				case 'file' :
					return field.files.length > 0;

				case 'textarea' :
					return field.value !== field.defaultValue;

				// Le navigateur normalise la valeur d'un champ (une couleur en minuscules, un nombre) : la valeur de
				// départ passe par un champ du même type avant d'être comparée.
				default : {
					const initial = document.createElement('input');
					initial.type = field.type;
					initial.value = field.defaultValue;
					return field.value !== initial.value;
				}

			}

		});

		return changed || [...panel.querySelectorAll('[contenteditable="true"]')].some(editor => {

			if(editor.dataset.started === '1') {
				return Editor.isChanged(editor);
			}

			return editor.textContent.trim() !== '' || editor.querySelector('img') !== null;

		});

	};

	static internalClose(panel, history = false) {

		if(panel.classList.contains('closing')) {
			return false;
		}

		// Toute fermeture passe ici, le retour arrière du navigateur compris. Un bandeau d'erreur ne se
		// ferme pas seul : levé dans le panneau, il part avec lui.
		Lime.Alert.hideStaticErrors();

		// Qui purge les couches rend lui-même ce qui vient après : recharger ici doublerait sa requête, ou écraserait la page qui arrive.
		if(
			Lime.History.purgingLayers === false && (
				panel.dataset.close === 'reload' ||
				panel.dataset.close === 'reloadIgnoreCascade' ||
				(history && panel.dataset.close === 'reloadOnHistory')
			)
		) {

			const query = new Ajax.Query(panel);

			// Restauration du scroll
			Lime.History.saveScroll(Lime.History.currentTimestamp);
			query.headers.set('x-requested-history', Lime.History.currentTimestamp);

			query
				.method('get')
				.waiter(panel.style.zIndex - 1, 333)
				.url(location.href)
				.fetch();

			if(panel.dataset.close !== 'reloadIgnoreCascade') {
				qsa('.panel[data-close="reloadOnCascade"]', panel => panel.dataset.close = 'reload');
			}

		}

		panel.classList.add('closing');
		panel.dispatchEvent(new CustomEvent('panelClose'));

		// No more panel open
		if(qsa('.panel.open:not(.closing)').length === 0) {
			panel.classList.add('closing-last');
			document.body.classList.remove('panel-open');
		}

		// La sortie de .panel.closing (lime.css, juiciness.css) ne doit pas durer plus que ce délai, sinon le panneau est retiré avant la fin.
		setTimeout(() => {

			if(panel.classList.contains('closing')) { // May have been reopen
				panel.dispatchEvent(new CustomEvent('panelAfterClose'));
				panel.remove();
			}

		}, 500);

		return true;
			
	};

	static header(panel, back, title, subTitle, header) {

		let h = '';
		h += '<div class="panel-header-content">';
			if(header) {
				h += header;
			} else {
				if(back || title || subTitle) {
					if(back) {
						h += '<div class="panel-back-wrapper">';
							h += '<a href="'+ back +'" class="panel-back">'+ Lime.Asset.icon('arrow-left-short') +'</a>';
							h += '<h2 class="panel-title">'+ title +'</h2>';
						h += '</div>';
					} else {
						h += '<h2 class="panel-title">'+ title +'</h2>';
					}
					if(subTitle) {
						h += '<div class="panel-header-subtitle">'+ subTitle +'</div>';
					}
				}
			}
		h += '</div>';

		if(panel.dataset.close !== 'never') {
			h += this.removeButton();
		}

		panel.qs('.panel-header').renderInner(h);
		return this;

	};

	static removeButton() {

		let h = '<a class="panel-close-desktop" onclick="Lime.Panel.closeLast()">'+ Lime.Asset.icon('x') +'</a>';
		// La croix de la feuille du téléphone, celle du menu principal : la feuille se ferme au même geste, au doigt comme à la souris.
		h += '<a class="panel-close-sheet util-sheet-close" onclick="Lime.Panel.closeLast()">'+ Lime.Asset.icon('x-lg') +'</a>';

		return h;

	};

	static body(panel, body) {
		panel.qs('.panel-body').renderInner(body);
		return this;
	};

	static footer(panel, footer) {
		panel.qs('.panel-footer').renderInner(footer);
		return this;
	};

}

Lime.Tab = class {

	static select(target, remember = true) {

		const tab = target.dataset.tab;
		const wrapper = target.firstParent('.tabs');

		wrapper.qsa('[data-tab]', node => {

			if(node.firstParent('.tabs') !== wrapper) {
				return;
			}

			if(node.getAttribute('data-tab') === tab) {
				node.classList.add('selected');
			} else {
				node.classList.remove('selected');
			}

		});

		if(wrapper.classList.contains('tabs-exclusive')) {

			wrapper.qsa('.tab-panel', panel => {

				if(panel.firstParent('.tabs') !== wrapper) {
					return;
				}

				panel.qsa('fieldset', field => field.disabled = (panel.classList.contains('selected') === false));

			});

		}

		if(wrapper.id && remember) {
			localStorage.setItem('tabs-'+ wrapper.id +'-selected', tab);
		}

		if(target.classList.contains('tab-item')) {
			this.reveal([target]);
		}

	}

	// `scrollIntoView()` ferait aussi défiler la page : seule la rangée défile ici. Elle sert aussi à la
	// colonne de filtre, qui devient une rangée défilante sur un écran étroit ; en colonne, rien ne
	// déborde en largeur et la garde ci-dessous la laisse. L'élément s'arrête au retrait de défilement
	// que la feuille donne à la rangée (`scroll-padding-inline`), comme le navigateur le ferait : une
	// rangée qui déborde jusqu'au bord de l'écran garde ainsi l'onglet ouvert à la marge du contenu.
	static reveal(items) {

		const moves = [];

		items.forEach(item => {

			const row = item.parentElement;

			if(row.scrollWidth <= row.clientWidth) {
				return;
			}

			const rowBox = row.getBoundingClientRect();
			const itemBox = item.getBoundingClientRect();
			const style = getComputedStyle(row);
			const start = rowBox.left + (parseFloat(style.scrollPaddingInlineStart) || 0);
			const end = rowBox.left + row.clientWidth - (parseFloat(style.scrollPaddingInlineEnd) || 0);

			if(itemBox.left < start) {
				moves.push([row, row.scrollLeft + itemBox.left - start]);
			} else if(itemBox.right > end) {
				moves.push([row, row.scrollLeft + itemBox.right - end]);
			}

		});

		moves.forEach(([row, scrollLeft]) => row.scrollLeft = scrollLeft);

	}

	static restore(wrapper, defaultTab, forceTab) {

		let tabName;

		if(wrapper.id) {
			tabName = forceTab || localStorage.getItem('tabs-'+ wrapper.id +'-selected') || defaultTab;
		} else {
			tabName = forceTab || defaultTab;
		}
		
		wrapper.qs(
			'.tab-item[data-tab="'+ tabName +'"]',
			node => this.select(node),
			() => this.select(wrapper.qs('.tab-item:first-child'), false)
		);

		history.removeArgument('tab');

	}

}

/*
 * Sous 768 px, une rangée d'onglets de tête défile jusqu'aux bords de l'écran, et son retrait de fin entre dans
 * sa course : une rangée dont tous les onglets tiennent défile encore de ce retrait. La barre de la souris ne se
 * peint que sous une rangée dont un onglet dépasse le bord visible, ce que la feuille ne sait pas lire sur toute la
 * course, puisqu'une animation de défilement ne voit qu'une position : `tabs-item-cut` le dit (`component.css`).
 * Le pixel de plus couvre la course, que le navigateur arrondit à l'entier.
 */
Lime.TabCut = class {

	// Le rappel ne fait que noter les rangées signalées : elles se lisent puis s'écrivent toutes à l'image suivante.
	// La classe change la hauteur de la rangée observée, qui se signalerait sinon dans le même rappel, et
	// `Lime.TabFold` suit la même rangée de tête en `fold` et y écrit dans son propre rappel : une mesure prise
	// ici serait vieille.
	static observer = new ResizeObserver(entries => {

		// Un onglet se rapporte à sa rangée.
		entries.forEach(entry => this.pending.add(entry.target.closest('.tabs-item')));

		if(this.frame === null) {

			this.frame = requestAnimationFrame(() => {

				const rows = Array.from(this.pending).filter(row => row !== null && row.isConnected);

				this.pending.clear();
				this.frame = null;

				this.apply(this.measure(rows));

			});

		}

	});

	static pending = new Set();
	static frame = null;

	// Les cibles suivies, pour cesser de suivre celles que la navigation retire (comme `Lime.FilterFold`).
	static observed = new Set();

	static observe(target) {
		this.observed.add(target);
		this.observer.observe(target);
	}

	static forget() {

		this.observed.forEach(target => {

			if(target.isConnected === false) {
				this.observer.unobserve(target);
				this.observed.delete(target);
			}

		});

	}

	// La rangée change de largeur avec l'écran, un onglet avec son libellé ou son compteur. Une rangée encore
	// masquée, dans un panneau qui s'ouvre, n'a pas de course : elle se mesure quand elle prend sa largeur.
	static refresh(rows) {

		this.forget();

		this.apply(this.measure(rows));

		rows.forEach(row => {
			this.observe(row);
			// La liste d'une rangée repliée, que `Lime.TabFold` range dans la rangée, part sous `body` à l'ouverture du
			// menu : seuls les onglets se suivent.
			row.querySelectorAll(':scope > .tab-item').forEach(item => this.observe(item));
		});

	}

	static measure(rows) {
		return rows.map(row => [row, row.scrollWidth - row.clientWidth > parseFloat(getComputedStyle(row).paddingInlineEnd) + 1]);
	}

	static apply(cuts) {
		cuts.forEach(([row, cut]) => row.classList.toggle('tabs-item-cut', cut));
	}

}

/*
 * Une rangée repliée ne déborde plus : sa largeur dépliée reste dans `data-fold-width` pour savoir quand
 * la déplier. Un onglet à `onclick` est rejoué sur l'original, la liste ouverte vivant sous `body`, hors
 * de la rangée que `Lime.Tab.select()` remonte.
 * La feuille décide seule des largeurs où une rangée se replie : `--tabs-h-fold` à 0 sur l'enveloppe la
 * laisse dépliée quoi qu'elle mesure, et elle défile alors (toute rangée sous 768 px, `component.css`).
 */
Lime.TabFold = class {

	static observer = new ResizeObserver(entries => this.refresh(entries.map(entry => entry.target.parentElement).filter(wrapper => wrapper !== null && wrapper.isConnected)));

	// Les rangées suivies, pour cesser de suivre celles que la navigation retire : une rangée retirée alors
	// qu'elle mesurait déjà zéro ne se signale pas, le tri se fait donc à chaque passage (comme `Lime.FilterFold`).
	static observed = new Set();

	static observe(row) {
		this.observed.add(row);
		this.observer.observe(row);
	}

	static forget() {

		this.observed.forEach(row => {

			if(row.isConnected === false) {
				this.observer.unobserve(row);
				this.observed.delete(row);
			}

		});

	}

	static refresh(wrappers) {

		this.forget();

		// Une rangée remplacée dans une rangée repliée n'a pas encore de largeur dépliée : elle se déplie pour la donner.
		wrappers.forEach(wrapper => {
			if(wrapper.querySelector(':scope > .tabs-item:not([data-fold-width])') !== null) {
				wrapper.classList.remove('tabs-h-folded');
			}
		});

		const folds = [];

		wrappers.forEach(wrapper => {

			const row = wrapper.querySelector(':scope > .tabs-item');

			if(row === null) {
				return;
			}

			// Une rangée encore masquée, dans un panneau qui s'ouvre, se mesure quand elle prend sa largeur.
			if(row.clientWidth === 0) {
				this.observe(row);
				return;
			}

			const folded = wrapper.classList.contains('tabs-h-folded');
			const width = folded ? parseInt(row.dataset.foldWidth) : row.scrollWidth;
			const foldable = (getComputedStyle(wrapper).getPropertyValue('--tabs-h-fold').trim() !== '0');

			folds.push([wrapper, row, width, (foldable && width > row.clientWidth), this.getHidden(this.getItems(row))]);

		});

		folds.forEach(([wrapper, row, width, fold, hidden]) => {

			// Une rangée qui se déplie masque son menu : sa liste ouverte, qui vit sous `body`, resterait sinon
			// affichée sans bouton pour la fermer.
			const menu = row.querySelector(':scope > .tab-item-menu');

			if(fold === false && menu !== null) {
				Lime.Dropdown.close(menu);
			}

			row.dataset.foldWidth = width;
			wrapper.classList.toggle('tabs-h-folded', fold);

			this.build(row, hidden);
			this.observe(row);

		});

	}

	// Ce que la page masque dans un onglet, comme une marque d'erreur qu'elle n'allume que sur la rangée,
	// reste masqué dans la liste, qui vit sous `body` hors de portée des règles de la page. Lu avant toute
	// écriture : la lecture d'un style calculé après un changement de classe force un recalcul.
	static getHidden(items) {
		return Array.from(items, item => Array.from(item.querySelectorAll('*'), node => getComputedStyle(node).display === 'none'));
	}

	// Un onglet qui ouvre son propre menu reste dans la rangée : replié, il ferait un menu dans un menu.
	static getItems(row) {
		return row.querySelectorAll(':scope > .tab-item:not(.tab-item-menu):not([data-dropdown])');
	}

	static build(row, hidden) {

		const items = Array.from(this.getItems(row));

		if(items.length === 0) {
			return;
		}

		const selected = items.find(item => item.classList.contains('selected')) ?? null;

		let menu = row.querySelector(':scope > .tab-item-menu');

		if(menu === null) {

			menu = document.createElement('a');
			menu.className = 'tab-item tab-item-menu';
			menu.setAttribute('data-dropdown', 'bottom-start');

			row.list = document.createElement('div');
			row.list.className = 'dropdown-list tab-item-menu-list';

			// Le repli prend la place des onglets qu'il range, avant ceux qui restent.
			const kept = row.querySelector(':scope > .tab-item[data-dropdown]');
			row.insertBefore(menu, kept);
			row.insertBefore(row.list, kept);

		}

		const overdue = items
			.filter(item => item !== selected)
			.reduce((sum, item) => sum + (parseInt(item.querySelector('.util-counter-danger')?.textContent) || 0), 0);

		// Une rangée de liens peut n'avoir aucun onglet choisi : le menu ne nomme alors rien.
		let label = document.createElement('span');

		if(selected !== null) {
			label = this.flatten(selected.cloneNode(true));
			label.querySelectorAll('.util-counter-danger, .tab-item-caret').forEach(node => node.remove());
		}

		// Le menu tient lieu de l'onglet choisi et en prend les classes, pour que les règles que la page pose
		// sur cet onglet, comme la couleur d'un journal, le suivent.
		menu.className = 'tab-item tab-item-menu';

		if(selected !== null) {
			menu.classList.add(...Array.from(selected.classList).filter(name => name !== 'tab-item'));
		}

		menu.innerHTML = Lime.Asset.icon('list') +
			'<span class="tab-item-menu-label">'+ label.innerHTML +'</span>' +
			'<span class="util-counter util-counter-danger">'+ (overdue > 0 ? overdue : '') +'</span>' +
			'<span class="tab-item-caret">'+ Lime.Asset.icon('caret-down-fill') +'</span>';

		row.list.classList.toggle('dropdown-list-2', items.length > 10);
		row.list.replaceChildren(...items.map((item, position) => {

			const entry = this.flatten(this.removeHidden(item.cloneNode(true), hidden[position]));

			// Les classes de la page sont écrites pour la rangée, sur fond clair : sur le fond sombre de la liste,
			// la couleur d'un journal rendait l'entrée choisie illisible.
			entry.className = item.classList.contains('selected') ? 'dropdown-item selected' : 'dropdown-item';

			return this.detach(entry, item);

		}));

	}

	// Une entrée de la liste est une copie : elle ne garde ni l'`id` de l'original, qui serait en double
	// dans la page, ni son `onclick`, qu'un clic rejoue sur l'original pour qu'il agisse là où il vit.
	static detach(entry, original) {

		entry.removeAttribute('id');

		if(entry.hasAttribute('onclick')) {
			entry.removeAttribute('onclick');
			entry.tabFoldItem = original;
		}

		return entry;

	}

	// Avant `flatten()` : `hidden` est relevé sur les nœuds de l'onglet, et chaque `<br>` remplacé par du
	// texte décalerait d'un rang ceux qui le suivent.
	static removeHidden(node, hidden) {

		Array.from(node.querySelectorAll('*'))
			.filter((child, index) => hidden[index])
			.forEach(child => child.remove());

		return node;

	}

	// Le menu et la liste tiennent sur une ligne, quelle que soit la mise en page de l'onglet.
	static flatten(node) {

		node.querySelectorAll('br').forEach(br => br.replaceWith(' '));
		node.querySelectorAll('.text-center').forEach(block => block.classList.remove('text-center'));

		return node;

	}

}

document.delegateEventListener('click', '.tab-item-menu-list .dropdown-item, .util-filter-options-fold-list .dropdown-item', function(e) {

	if(this.tabFoldItem !== undefined) {
		e.preventDefault();
		this.tabFoldItem.click();
	}

});

// En bulle, après l'`onclick` qui sélectionne l'onglet : le délégué écoute en capture par défaut.
document.delegateEventListener('click', '.tabs-h-fold > .tabs-item > .tab-item:not(.tab-item-menu)', function() {
	Lime.TabFold.refresh([this.firstParent('.tabs-h-fold')]);
}, {capture: false});

/*
 * Une rangée d'options de filtre trop longue pour sa ligne garde sa première option, l'option choisie et ce qui
 * tient encore à leur suite, et range le reste dans une option de plus, en fin de rangée. À la différence de
 * `Lime.TabFold`, le repli est partiel, et il se décide sur la largeur du conteneur : `util-filter-options` se
 * cale sur son contenu (`width: fit-content`), et une rangée repliée ne mesurerait plus que ce qu'elle garde.
 * La rangée occupe donc seule la largeur de son conteneur : un voisin dans le même conteneur flex n'est pas
 * décompté, et la rangée le pousse hors de la ligne.
 * Le libellé de l'option de plus vient de la vue (`data-fold-singular`, `data-fold-plural`), qui le traduit.
 */
Lime.FilterFold = class {

	// La rangée change de largeur avec sa police, son conteneur avec la page : les deux se suivent.
	static observer = new ResizeObserver(entries => {

		this.refresh(Array.from(new Set(entries.flatMap(entry => (
			entry.target.classList.contains('util-filter-options-fold') ?
				[entry.target] :
				Array.from(entry.target.querySelectorAll(':scope > .util-filter-options-fold'))
		)))).filter(row => row.isConnected));

	});

	// Les cibles suivies, pour cesser de suivre celles que la navigation retire. Une cible retirée alors qu'elle
	// mesurait déjà zéro, dans un panneau masqué, ne se signale pas : le tri se fait donc à chaque passage, pas
	// sur la notification de la cible.
	static observed = new Set();

	static observe(target) {
		this.observed.add(target);
		this.observer.observe(target);
	}

	static forget() {

		this.observed.forEach(target => {

			if(target.isConnected === false) {
				this.observer.unobserve(target);
				this.observed.delete(target);
			}

		});

	}

	static refresh(rows) {

		this.forget();

		// Les options rangées avant la mesure, pour savoir si la liste ouverte reste juste.
		const before = new Map(rows.map(row => [row, Array.from(row.querySelectorAll(':scope > .is-folded'))]));

		// Écrire : tout déplier pour mesurer, l'option de plus visible au plus long de son libellé, et l'option
		// choisie à sa largeur entière, qu'elle ne perd qu'une fois la rangée repliée.
		rows.forEach(row => {

			row.classList.add('util-filter-options-folded');
			row.dataset.foldMeasure = '';
			row.querySelectorAll(':scope > .is-folded').forEach(item => item.classList.remove('is-folded'));

			this.wrapText(row.querySelector(':scope > .util-filter-option.is-selected'));
			this.getMore(row).textContent = this.getLabel(row, this.getItems(row).length - 1);

		});

		// Lire.
		const folds = rows.map(row => {

			const container = row.parentElement;

			// Une rangée encore masquée, dans un panneau qui s'ouvre, se mesure quand elle prend sa largeur.
			if(container.clientWidth === 0) {
				return {row, available: null};
			}

			const style = getComputedStyle(row);
			const containerStyle = getComputedStyle(container);

			return {
				row,
				available: container.clientWidth -
					parseFloat(containerStyle.paddingLeft) - parseFloat(containerStyle.paddingRight) -
					parseFloat(style.marginLeft) - parseFloat(style.marginRight) -
					parseFloat(style.paddingLeft) - parseFloat(style.paddingRight),
				gap: parseFloat(style.columnGap),
				items: Array.from(this.getItems(row), item => [item, item.getBoundingClientRect().width]),
				more: this.getMore(row).getBoundingClientRect().width,
				hidden: Lime.TabFold.getHidden(this.getItems(row))
			};

		});

		// Écrire.
		folds.forEach(({row, available, gap, items, more, hidden}) => {

			delete row.dataset.foldMeasure;

			this.observe(row);
			this.observe(row.parentElement);

			const total = (available === null) ? 0 : items.reduce((sum, [, width]) => sum + gap + width, -gap);

			if(available === null || total <= available) {

				if(before.get(row).length > 0) {
					Lime.Dropdown.close(this.getMore(row));
				}

				row.classList.remove('util-filter-options-folded');
				row.list.replaceChildren();
				return;

			}

			// La première option, qui ne filtre rien, et l'option choisie restent ; les suivantes restent dans leur
			// ordre tant qu'elles tiennent avant l'option de plus, et la première qui ne tient pas arrête la rangée.
			const [first] = items;
			const selected = items.find(([item]) => item.classList.contains('is-selected')) ?? first;
			const kept = new Set([first[0], selected[0]]);

			let used = first[1] + (selected === first ? 0 : gap + selected[1]) + gap + more;

			for(const [item, width] of items) {

				if(kept.has(item)) {
					continue;
				}

				if(used + gap + width > available) {
					break;
				}

				kept.add(item);
				used += gap + width;

			}

			const folded = items.flatMap(([item], position) => kept.has(item) ? [] : [[item, position]]);
			folded.forEach(([item]) => item.classList.add('is-folded'));

			// Une liste ouverte qui ne range plus les mêmes options se ferme : elle reste sinon à l'ancienne place
			// de l'option de plus, avec les entrées d'avant.
			const previous = before.get(row);

			if(
				previous.length !== folded.length ||
				previous.some((item, position) => item !== folded[position][0])
			) {
				Lime.Dropdown.close(this.getMore(row));
			}

			this.getMore(row).textContent = this.getLabel(row, folded.length);

			row.list.classList.toggle('dropdown-list-2', folded.length > 10);
			row.list.replaceChildren(...folded.map(([item, position]) => {

				const entry = Lime.TabFold.flatten(Lime.TabFold.removeHidden(item.cloneNode(true), hidden[position]));
				entry.className = 'dropdown-item';

				return Lime.TabFold.detach(entry, item);

			}));

		});

	}

	static getItems(row) {
		return row.querySelectorAll(':scope > .util-filter-option:not(.util-filter-option-more)');
	}

	// L'option de plus et sa liste, créées une fois en fin de rangée. La liste est tenue par la rangée, comme
	// celle de `Lime.TabFold` : ouverte, elle vit sous `body` et n'est plus la sœur de l'option.
	static getMore(row) {

		let more = row.querySelector(':scope > .util-filter-option-more');

		if(more === null) {

			more = document.createElement('a');
			more.className = 'util-filter-option util-filter-option-more dropdown-toggle';
			more.setAttribute('data-dropdown', 'bottom-end');

			row.list = document.createElement('div');
			row.list.className = 'dropdown-list util-filter-options-fold-list';

			row.append(more, row.list);

		}

		return more;

	}

	static getLabel(row, count) {
		return (count > 1 ? row.dataset.foldPlural : row.dataset.foldSingular).replace('{value}', count);
	}

	// `text-overflow` ne raccourcit pas un nœud texte posé directement dans un conteneur flex : le texte de l'option
	// choisie passe dans un élément, une fois.
	static wrapText(option) {

		if(option === null || option.querySelector(':scope > .util-filter-option-text') !== null) {
			return;
		}

		const text = document.createElement('span');
		text.className = 'util-filter-option-text';
		text.append(...Array.from(option.childNodes).filter(node => node.nodeType === Node.TEXT_NODE));

		option.prepend(text);

	}

}

Lime.Dropdown = class {

	static mutationObserver = {};
	static clickListener = {};

	// Les menus en plein écran qui quittent l'historique (close()), par identifiant de leur bouton
	static closing = {};

	// La part de la fenêtre que l'utilisateur voit, en pixels depuis son haut. C'est la fenêtre entière,
	// sauf dans une iframe agrandie à la hauteur de son contenu : elle ne défile jamais et déborde de
	// l'écran, et seule la page qui l'intègre sait ce qu'elle en montre. Elle le lui dit ici.
	static visibleArea = null;

	static getVisibleArea() {
		return this.visibleArea ?? {top: 0, height: window.innerHeight};
	}

	static toggle(button, position) {

		// Fermeture du dropdown actuellement ouvert
		if(position === 'close') {

			const button = qs('[data-dropdown-display]');

			if(button !== null) {
				this.close(button);
			}

		} else {

			if(button.hasAttribute('data-dropdown-display')) {
				this.close(button);
			} else {
				this.open(button, position);
			}

		}

	};

	static open(button, position) {

		if(button.id === '') {
			button.id = 'dropdown-'+ ++Lime.counter;
		}

		const list = Lime.Dropdown.getListFromButton(button);

		// Un bouton collé dans un éditeur peut nommer par `data-dropdown-id` la liste d'un autre menu de la page
		if(isUnderEditable(button) && isUnderEditable(list) === false) {
			return;
		}

		this.purge();

		if(isUnderEditable(list)) {
			list.setAttribute('data-dropdown-editable', '');
		}

		list.classList.add('dropdown-list-open');
		// Hors du flux dès sa mesure par `isFullscreen()` : posée dans `body`, une grille sous 1200 px quand le gabarit
		// a un rail, elle tomberait dans sa première colonne et paraîtrait plus haute qu'elle n'est.
		list.style.position = 'absolute';

		list.insertAdjacentHTML('beforebegin', '<div '+ 'data-dropdown-id'.attr(button.dataset.dropdownId +'-placeholder') +' class="dropdown-placeholder"></div>');
		document.body.insertAdjacentElement('beforeend', list);

		button.dispatchEvent(new CustomEvent('dropdownBeforeShow', {
			detail: {button: button, list: list}
		}));

		if(this.isFullscreen(list)) {
			this.openFullscreen(button, list);
		} else {
			this.openAround(button, position, list);
		}

		button.dispatchEvent(new CustomEvent('dropdownAfterShow', {
			detail: {button: button, list: list}
		}));

		this.startCloseListener(button);

	};

	static isFullscreen(list) {

		// dropdown-list-minimalist ouvre en plein écran à toute largeur, au rang du tactile, alors que son
		// nom ne dit que l'aplat qu'elle retire (lime.css). Un panneau sans aplat qui reste près de son
		// bouton prend dropdown-list-unstyled, que ce test ne lit pas.
		if(
			isTouch() || // Mobile
			list.classList.contains('dropdown-list-minimalist')
		) {
			return true;
		} else {

			const windowHeight = window.innerHeight;
			const windowWidth = window.innerWidth;

			if(window.matchMedia('(min-width: 1200px)').matches) {
				return false;
			}

			// Fullscreen if height is too high
			const listBounding = list.getBoundingClientRect();
			const listHeight = listBounding.height

			return (listHeight > windowHeight - 200);

		}

	};

	static openFullscreen(button, list) {

		Lime.History.pushLayer(button, () => this.internalClose(button), document.location.href, null);

		document.body.classList.add('dropdown-fullscreen-open');

		button.setAttribute('data-dropdown-display', 'fullscreen');

		const windowWidth = window.innerWidth;
		const visibleArea = this.getVisibleArea();

		list.style.position = 'absolute';
		list.style.maxHeight = (visibleArea.height - 3 * rem()) +'px';

		// Laisse le temps pour recalculer la taille de l'élément
		setTimeout(() => {

			const listBounding = list.getBoundingClientRect();

			const positionX = (windowWidth - listBounding.width) / 2;
			const positionY = visibleArea.top + (visibleArea.height - listBounding.height) / 2;

			const translateX = positionX - listBounding.left;
			const translateY = positionY - listBounding.top;

			list.style.transform = 'translate('+ translateX +'px, '+ translateY +'px)';
			list.insertAdjacentHTML('afterend', '<div '+ 'data-dropdown-id'.attr(button.dataset.dropdownId +'-backdrop') +' class="dropdown-backdrop" style="z-index: '+ Lime.getZIndex() +'"></div>');
			list.style.zIndex = Lime.getZIndex();

		}, 5)

	};

	static isOpen(button) {
		return button.dataset.dropdownDisplay !== undefined;
	}

	static openAround(button, position, list) {

		button.setAttribute('data-dropdown-display', 'around');

		const isTop = position.startsWith('top');

		let offsetX = (button.dataset.dropdownOffsetX === undefined) ? 5 : parseFloat(button.dataset.dropdownOffsetX) * rem();
		let offsetY = (button.dataset.dropdownOffsetY === undefined) ? (isTop ? -5 : 5) : parseFloat(button.dataset.dropdownOffsetY) * rem();

		button.stick = new Lime.Stick(
			button,
			list,
			position,
			{
				x: offsetX,
				y: offsetY
			}
		);

		list.style.zIndex = Lime.getZIndex();
		list.classList.add(isTop ? 'dropdown-list-top' : 'dropdown-list-bottom');

	};

	static startCloseListener(button) {

		// Si on clique quelque part sauf sur le dropdown
		// Eviter que l'événement soit pris dans le clic en cours
		this.clickListener[button.id] = (e) => {

			// Un menu ouvert au survol se ferme quand la souris le quitte, et un clic ne le ferme qu'une fois épinglé :
			// l'écoute reste posée pour ce moment-là
			if(
				isTouch() === false &&
				button.dataset.dropdownHover === 'true' &&
				this.pinned !== button
			) {
				watch();
				return;
			}

			// Le chemin de l'événement est relevé à son envoi : un écouteur passé avant celui-ci peut avoir retiré la
			// cible de la page, une entrée de liste qu'un choix redessine, et ses parents d'alors restent ceux qui
			// disent si le clic est dans la liste.
			const kept = e.composedPath().some(node => node instanceof Element && node.dataset.dropdownKeep !== undefined);

			if(kept) {
				watch();
			} else {

				// Un clic né du clavier a un `detail` nul : l'entrée choisie ainsi disparaît avec la liste
				const focused = (e.detail === 0 && this.hasFocus(button));

				this.close(button);

				if(focused) {
					this.restoreFocus(button);
				}

			}

		};

		const watch = () => setTimeout(() => document.addEventListener('click', this.clickListener[button.id], {once: true}), 0);

		watch();

		// Si le bouton est supprimé en dur
		this.mutationObserver[button.id] = new MutationObserver(mutations => {

			if(document.body.contains(button)) {
				return;
			}

			const list = Lime.Dropdown.getListFromButton(button);

			if(this.isFullscreen(list)) { // Mobile

				Lime.History.getElementsOfLayers()
					.filter(button => button.hasAttribute('data-dropdown-display'))
					.forEach(button => {

						if(document.body.contains(button) === false) {
							this.close(button);
						}

					});

			} else {

				this.close(button);

			}

		});

		// pass in the target node, as well as the observer options
		this.mutationObserver[button.id].observe(document.body, {
			childList: true,
			subtree: true
		});

	};

	static purge(type = null) {

		const buttons = qsa(
			type === null ?
				'[data-dropdown-display]' :
				'[data-dropdown-display="'+ type +'"]'
		);

		return Promise.all(Array.from(buttons, button => this.close(button)));

	};

	// Échap ferme le dernier menu ouvert (`Lime.Escape`)
	static closeEscape() {

		const buttons = qsa('[data-dropdown-display]');

		if(buttons.length === 0) {
			return false;
		}

		const button = buttons[buttons.length - 1];
		const focused = this.hasFocus(button);

		this.close(button);

		if(focused) {
			this.restoreFocus(button);
		}

		return true;

	};

	static hasFocus(button) {
		return (this.getListFromButton(button)?.contains(document.activeElement) === true);
	};

	/*
	 * La liste ouverte est déplacée à la fin de la page : laissé sur le bouton, le clavier n'atteindrait ses entrées
	 * qu'après tout le reste. Il entre donc sur la première entrée qui le prend, sans faire défiler la page.
	 */
	static focusList(button) {

		const item = Array.from(this.getListFromButton(button).querySelectorAll('a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select, textarea'))
			.find(node => node.offsetParent !== null);

		if(item !== undefined) {
			item.focus({preventScroll: true});
		}

	};

	// Le clavier pris dans la liste revient au bouton qui l'a ouverte, ou au champ qu'il porte quand le bouton
	// lui-même ne le prend pas : sans quoi il reste sur une liste fermée
	static restoreFocus(button) {
		(button.tabIndex >= 0 ? button : button.qs('input:not([hidden])') ?? button).focus();
	};

	/**
	 * Un menu en plein écran quitte l'historique par un retour arrière que le navigateur joue plus tard : la promesse
	 * rendue se tient une fois ce retour joué. Ce qui pose une entrée d'historique après la fermeture l'attend, sans
	 * quoi le retour la prend pour celle du menu.
	 */
	static close(button) {

		switch(button.getAttribute('data-dropdown-display')) {

			case 'fullscreen' :
				// Pendant le retour, le menu n'a plus de couche à dépiler : un second appel rend la promesse du premier
				this.closing[button.id] ??= Promise.resolve(Lime.History.popLayer(button)).finally(() => delete this.closing[button.id]);
				return this.closing[button.id];

			case 'around' :
				this.internalClose(button);
				break;

		}

		return Promise.resolve();

	};

	static internalClose(button) {

		if(this.mutationObserver[button.id] === undefined) { // Already closed
			return false;
		}

		this.mutationObserver[button.id].disconnect();
		delete this.mutationObserver[button.id];

		document.removeEventListener('click', this.clickListener[button.id], {once: true})
		delete this.clickListener[button.id];

		if(this.pinned === button) {
			this.pinned = null;
		}

		if(document.body.contains(button) === false) {

			qs(Lime.Dropdown.getSelector(button, 'list'), list => {

				list.remove();
				document.body.classList.remove('dropdown-fullscreen-open');

			})

			qs(Lime.Dropdown.getSelector(button, 'backdrop'), backdrop => backdrop.remove());

		} else {

			const list = Lime.Dropdown.getListFromButton(button);

			switch(button.getAttribute('data-dropdown-display')) {

				case 'fullscreen' :
					this.internalCloseFullscreen(button, list);
					break;

				case 'around' :
					this.internalCloseAround(button, list);
					break;

			}

			button.removeAttribute('data-dropdown-display');

			list.classList.remove('dropdown-list-open');

		}

		return true;

	};

	static internalCloseFullscreen(button, list) {

		list.style.position = '';
		list.style.maxHeight = '';
		list.style.transform = '';

		list.classList.add('fullscreen-closing');
		qs(Lime.Dropdown.getSelector(button, 'backdrop'), node => node.classList.add('fullscreen-closing'));

		// La sortie de .fullscreen-closing (lime.css, juiciness.css) ne doit pas durer plus que ce délai, sinon la liste est coupée avant la fin.
		setTimeout(() => {

			list.classList.remove('fullscreen-closing');
			list.style.zIndex = '';

			this.closePlaceholder(button, list)

		}, 250);

		document.body.classList.remove('dropdown-fullscreen-open');

	};

	static internalCloseAround(button, list) {

		list.style.zIndex = '';

		this.closePlaceholder(button, list);

		button.stick.destroy();

	};

	static closePlaceholder(button, list) {

		qs(Lime.Dropdown.getSelector(button, 'placeholder'), placeholder => {

			placeholder.insertAdjacentElement('afterend', list);
			placeholder.remove();

		}, () => {
			list.remove();
		});

		qs(Lime.Dropdown.getSelector(button, 'backdrop'), node => node.remove());

	}

	// L'identifiant vient du bouton, que le collage d'une page peut avoir écrit : échappé, il ne sort pas de la valeur
	// du sélecteur, mais peut encore nommer la liste d'un autre menu, ce que `open()` refuse depuis un éditeur
	static getSelector(button, part) {
		return '[data-dropdown-id="'+ CSS.escape(button.dataset.dropdownId +'-'+ part) +'"]';
	}

	static getListFromButton(button) {

		let list = null;

		if(button.dataset.dropdownId) {
			list = qs(Lime.Dropdown.getSelector(button, 'list'));
		}

		if(list === null) {

			list = button.nextElementSibling;

			if(list === null || list.classList.contains('dropdown-list') === false) {
				throw "Missing dropdown target for button #"+ button.id;
			} else {
				button.setAttribute('data-dropdown-id', button.id);
				list.setAttribute('data-dropdown-id', button.id +'-list');
			}

		}

		list.button = button;

		return list;

	};

	static hoverActive = null;
	static hoverTrigger = null;
	static hoverPending = null;
	static hoverActivating = null;

	// Le bouton dont le clic a épinglé le menu ouvert au survol : la souris qui sort ne le ferme plus, et le survol
	// d'un autre menu ne le remplace pas. Toute fermeture le retire (internalClose()).
	static pinned = null;

	static hoverEnter(button) {

		if(isTouch()) {
			return;
		}

		if(this.pinned !== null && this.pinned !== button) {
			return;
		}

		if(this.hoverActive !== button && this.hoverTrigger !== null) {
			this.hoverTrigger.call(this.hoverTrigger);
		}

		clearTimeout(this.hoverPending);

		if(Lime.Dropdown.isOpen(button)) {
			return;
		}

		button.addEventListener('dropdownAfterShow', (e) => {

			const list = e.detail.list;

			if(list.dataset.dropdownHoverLoaded === undefined) {

				list.addEventListener('mouseenter', () => {

					clearTimeout(this.hoverPending);

				});

				list.addEventListener('mouseleave', () => {

					this.hoverTrigger = () => {

						if(button.dataset.dropdownDisplay && this.pinned !== button) {
							Lime.Dropdown.close(button);
						}

						this.hoverActive = null;

					};

					this.hoverPending = setTimeout(this.hoverTrigger, parseInt(button.dataset.dropdownLeaveTimeout || 500));

				});

				list.dataset.dropdownHoverLoaded = 'true';

			}

		}, {once: true});

		this.hoverActivating = setTimeout(() => {

			if(Lime.Dropdown.isOpen(button)) {
				this.hoverActivating = null;
				return;
			}

			Lime.Dropdown.open(button, button.dataset.dropdown);
			this.hoverActive = button;
			this.hoverActivating = null;

		}, parseInt(button.dataset.dropdownEnterTimeout || 250));

	};

	static hoverLeave(button) {

		if(isTouch()) {
			return;
		}

		if(this.hoverActivating !== null) {
			clearTimeout(this.hoverActivating);
			this.hoverActivating = null;
			return;
		}

		this.hoverTrigger = () => {

			if(button.dataset.dropdownDisplay && this.pinned !== button) {
				Lime.Dropdown.close(button);
			}

			this.hoverActive = null;

		};

		this.hoverPending = setTimeout(this.hoverTrigger, parseInt(button.dataset.dropdownLeaveTimeout || 500));

	}

	/*
	 * Le clic sur le bouton d'un menu au survol arrive presque toujours quand le survol l'a déjà ouvert : il l'épingle
	 * au lieu de le refermer sous le pointeur, et seul le clic suivant le ferme.
	 */
	static togglePin(button) {

		if(this.pinned === button) {
			this.close(button);
			return;
		}

		clearTimeout(this.hoverActivating);
		this.hoverActivating = null;
		clearTimeout(this.hoverPending);

		if(this.isOpen(button) === false) {
			this.open(button, button.dataset.dropdown);
		}

		this.hoverActive = button;
		this.pinned = button;

	}

	/*
	 * Un bouton qui agit lui-même au clic (un lien, un envoi ajax, un onclick) garde son geste : son menu au survol
	 * n'est qu'un aperçu, que le clic n'épingle pas.
	 */
	static isHoverOnly(button) {
		return ['href', 'data-ajax', 'data-ajax-submit', 'data-get', 'data-href', 'onclick'].every(attribute => button.hasAttribute(attribute) === false);
	}

}

document.delegateEventListener('mouseenter', '[data-dropdown-hover]', function(e) {

	e.preventDefault();

	Lime.Dropdown.hoverEnter(this);

});

Lime.Stick = class {

	element;
	free;
	placement;
	offset;

	events;

	constructor(element, free, placement, offset) {

		this.element = element;
		this.free = free;
		this.placement = placement;
		this.offset = offset;

		this.free.style.position = 'absolute';

		this.events = () => {
			this.move();
		};

		window.addEventListener('resize', this.events);
		window.addEventListener('scroll', this.events);

		this.move();

	}
	
	move() {

		const elementBounds = this.element.getBoundingClientRect();
		const freeBounds = this.free.getBoundingClientRect();

		let translateX = 0;
		let translateY = 0;

		if(this.free.style.transform) {

			const transform = this.free.style.transform
				.slice(10, -1)
				.split(', ')
				.map(parseFloat);

			translateX += transform[0];
			translateY += transform[1];

		}

		let placement = this.placement;

		if(placement.startsWith('auto')) {

			placement = (elementBounds.bottom + freeBounds.height > window.innerHeight) ?
				'top' :
				'bottom';

		}

		let offsetY = this.offset.y ?? 0;

		// Un élément posé dessous qui sortirait du bas de la fenêtre s'ouvre dessus quand il y tient : la roue d'une
		// ligne au bas d'un panneau, qui ne défile pas, cacherait sinon ses dernières entrées
		if(
			placement.startsWith('bottom') &&
			elementBounds.bottom + offsetY + freeBounds.height > window.innerHeight &&
			elementBounds.top - offsetY - freeBounds.height >= 0
		) {
			placement = 'top'+ placement.slice('bottom'.length);
			offsetY = -offsetY;
		}

		let placementX;

		if(placement === 'right') {

			translateX += elementBounds.right + (this.offset.x ?? 0);
			translateY += elementBounds.top + ((elementBounds.height - freeBounds.height) / 2);

		} else {

			if(placement.endsWith('start') && elementBounds.left + freeBounds.width < window.innerWidth) {
				placementX = 'start';
			} else if(placement.endsWith('center') && elementBounds.left + freeBounds.width / 2 < window.innerWidth) {
				placementX = 'center';
			} else if(placement.endsWith('end') && elementBounds.left - freeBounds.width > 0) {
				placementX = 'end';
			} else {
				placementX = (elementBounds.left < window.innerWidth / 2) ? 'start' : 'end';
			}

			let left;

			if(placementX === 'start') {
				left = elementBounds.left;
			} else if(placementX ==='center') {
				left = (elementBounds.left + elementBounds.width / 2 - freeBounds.width / 2);
			} else {
				left = (elementBounds.right - freeBounds.width);
			}

			left += (this.offset.x ?? 0);

			// clientWidth et non innerWidth, qui compte la barre de défilement
			const viewportWidth = document.documentElement.clientWidth;

			// La marge horizontale ne déplace rien, le calcul partant de la bordure : elle ne sert qu'à tenir l'élément loin des bords de l'écran
			const freeStyle = window.getComputedStyle(this.free);
			const marginLeft = parseFloat(freeStyle.marginLeft);
			const marginRight = parseFloat(freeStyle.marginRight);

			if(freeBounds.width + marginLeft + marginRight <= viewportWidth) {
				left = Math.max(marginLeft, Math.min(left, viewportWidth - freeBounds.width - marginRight));
			} else {
				// Plus large que l'écran, d'une fraction de pixel comme d'un vrai débord : l'élément part du bord gauche
				left = Math.max(0, Math.min(left, viewportWidth - freeBounds.width));
			}

			translateX += left;

			if(placement.startsWith('top')) {
				translateY += (elementBounds.top - freeBounds.height);
			} else if(placement.startsWith('bottom')) {
				translateY += elementBounds.bottom;
			} else if(placement.startsWith('center')) {
				translateY += (window.innerHeight - freeBounds.height) / 2;
			}

		}

		translateX -= freeBounds.left;
		translateY += offsetY - freeBounds.top;

		this.free.style.transform = 'translate('+ translateX +'px, '+ translateY +'px)';

	}

	destroy() {

		this.free.style.transform = '';
		this.free.style.position = '';

		window.removeEventListener('resize', this.events);
		window.removeEventListener('scroll', this.events);

	}

}

/**
 * Le sprite des icônes (`<use>` vers un fichier externe) se relance quand le navigateur l'a raté.
 * Firefox, mesuré sous Firefox 151, charge cette ressource une seule fois par document et par adresse
 * sans `#nom` (`ExternalResourceMap::RequestResource`, dom/base/Document.cpp), et garde jusqu'à la
 * fin du document un chargement raté ou interrompu, sans jamais le refaire. La navigation ajax garde le
 * document, donc un seul raté vide toutes les icônes jusqu'au prochain rechargement complet. Une
 * adresse nouvelle (`?r=<n>`) ouvre une autre entrée, donc un autre chargement.
 * Ce code se retire quand Firefox refait un chargement raté, ou quand le sprite n'est plus externe.
 */
Lime.Asset = class {

	static SPRITE = '/static/framework/util/lib/bootstrap-icons-1.13.1.svg';

	// Plusieurs relances seulement parce qu'un réseau qui revient par à-coups peut faire rater la
	// suivante ; chacune retélécharge le sprite, d'où la borne.
	static SPRITE_RETRIES_MAX = 3;

	// Une relance se charge sans que la page le voie, et l'icône mesure 0x0 tant qu'elle est en route :
	// une mesure faite dans ce délai ne dit pas un nouveau raté. 10 s couvrent les 266 ko compressés du
	// sprite à 27 ko/s.
	static SPRITE_RELOAD_DELAY = 10000;

	// Plusieurs sondes pour qu'une icône au nom absent du sprite, qui mesure 0x0 sur un sprite sain, ne
	// décide pas seule d'une relance.
	static SPRITE_PROBES = 3;

	// L'adresse vaut pour tout le document : les icônes posées par le serveur ou par icon() après une
	// relance la prennent aussi.
	static sprite = this.SPRITE;
	static spriteRetries = 0;
	static spriteReloadedAt = null;
	static spriteObserver = null;

	static icon(name) {

		return '<svg class="asset-icon asset-icon-'+ name +'" fill="currentColor">'+
			'<use xlink:href="'+ this.sprite +'#'+ name +'"/>'+
			'</svg>';

	}

	/**
	 * Jusqu'à trois mesures, sur les trois premières icônes affichées, toutes avant d'écrire : un sprite
	 * chargé leur donne une boite, un sprite raté les laisse toutes à 0x0. Une icône au nom absent du sprite ne
	 * fait donc pas recharger un navigateur sain. Une icône sous un `display: none` mesure 0 elle aussi,
	 * d'où getClientRects(), vide dans ce cas.
	 * Avant le `load` du document, le sprite peut être encore en route : la mesure attend
	 * `readyState === 'complete'`, et le `load` la déclenche.
	 */
	static checkSprite() {

		if(
			document.readyState !== 'complete' ||
			document.visibilityState !== 'visible' ||
			navigator.onLine === false ||
			this.spriteRetries >= this.SPRITE_RETRIES_MAX ||
			(this.spriteReloadedAt !== null && performance.now() - this.spriteReloadedAt < this.SPRITE_RELOAD_DELAY)
		) {
			return;
		}

		const uses = [];

		for(const use of qsa('svg.asset-icon > use')) {

			if(use.parentNode.getClientRects().length > 0) {

				uses.push(use);

				if(uses.length === this.SPRITE_PROBES) {
					break;
				}

			}

		}

		if(uses.length === 0) {
			return;
		}

		const drawn = uses.some(use => {
			const box = use.getBBox();
			return (box.width > 0 || box.height > 0);
		});

		if(drawn) {
			return;
		}

		this.reloadSprite();

	}

	static reloadSprite() {

		this.spriteRetries++;
		this.spriteReloadedAt = performance.now();
		this.sprite = this.SPRITE +'?r='+ this.spriteRetries;

		this.renewSprite(document.documentElement);

		if(this.spriteObserver === null) {

			// Ce que l'ajax injecte ensuite porte encore l'adresse nue écrite par le serveur.
			this.spriteObserver = new MutationObserver(mutations => mutations.forEach(mutation => mutation.addedNodes.forEach(node => {
				if(node.nodeType === Node.ELEMENT_NODE) {
					this.renewSprite(node);
				}
			})));

			this.spriteObserver.observe(document.documentElement, {childList: true, subtree: true});

		}

	}

	static renewSprite(root) {

		const selector = 'use[*|href^="'+ this.SPRITE +'"]';
		const uses = [...root.querySelectorAll(selector)];

		if(root.matches(selector)) {
			uses.push(root);
		}

		uses.forEach(use => {

			[['http://www.w3.org/1999/xlink', 'href'], [null, 'href']].forEach(([namespace, name]) => {

				const href = use.getAttributeNS(namespace, name);

				if(href !== null && href.startsWith(this.sprite +'#') === false) {
					use.setAttributeNS(namespace, name, this.sprite + href.slice(href.indexOf('#')));
				}

			});

		});

	}

};

document.addEventListener('navigation.wakeup', () => Lime.Asset.checkSprite());
document.addEventListener('visibilitychange', () => Lime.Asset.checkSprite());
window.addEventListener('load', () => Lime.Asset.checkSprite());
window.addEventListener('online', () => Lime.Asset.checkSprite());
window.addEventListener('pageshow', event => {
	if(event.persisted) {
		Lime.Asset.checkSprite();
	}
});

Lime.Search = class {

	static toggle(selector) {

		if(qs(selector).toggle() === 'removeHide') {
			window.scrollTo(0, 0);
		}

	}

}

Lime.Quick = class {

	static start(module, button) {

		if(button.dataset.dropdown === undefined) {

			new Ajax.Query(button)
				.url('/@module/' + module + '/quick')
				.body(button.post())
				.fetch()
				.then((json) => {

					// Un champ qui s'ouvre lui-même (`UtilSetting::setQuickFieldResolver()`) se pose dans la page, sans liste
					// déroulante
					const template = document.createElement('template');
					template.innerHTML = json.field;

					if(template.content.firstElementChild?.hasAttribute('data-quick-own')) {
						document.body.renderAdjacentHTML('beforeend', json.field);
						return;
					}

					// Gestion de la concurrence en cas de double-click
					if(button.dataset.dropdown) {
						return;
					}

					button.dataset.dropdown = 'bottom-center';
					button.insertAdjacentHTML('afterend', '<div class="dropdown-list dropdown-list-minimalist util-quick-dropdown" data-dropdown-keep></div>');

					const list = button.nextElementSibling;

					button.addEventListener('dropdownAfterShow', () => {

						list.renderInner(json.field);

						setTimeout(() => list.qs(
							'.util-quick-form select',
							(node) => node.focus(),
							() => list.qs(
								'.util-quick-form input',
								(node) => node.matches('[data-autocomplete-url]') ? AutocompleteField.focus(node) : node.select(),
								() => list.qs('.util-quick-form textarea', (node) => {
									node.focus();
									node.setSelectionRange(node.value.length, node.value.length);
								})
							)
						), 50);


					});


					Lime.Dropdown.open(button, 'bottom-center');

				});

		}

	}

}

document.delegateEventListener('mouseleave', '[data-dropdown-hover]', function(e) {

	e.preventDefault();

	Lime.Dropdown.hoverLeave(this);

});

// Le défilement horizontal d'un bloc (un plan, une frise, un tableau large)
// survit à un rendu ajax : il est noté par id, et reposé sur le bloc qui revient.
// Sans ça, la moindre modification renvoie l'utilisateur tout à gauche.
// Le défilement vertical ne survit que sur un bloc marqué data-keep-scroll-top
// (une liste qu'on parcourt en ouvrant ses éléments un à un) : partout ailleurs,
// un bloc qui revient sous le même id, un panneau qu'on rouvre sur un autre
// élément par exemple, doit repartir du haut.
// Un bloc marqué data-own-scroll-left tient lui-même son défilement horizontal :
// le socle ne le repose pas, et le bloc revient à gauche sauf si son script le
// place. C'est le cas d'un bloc qui garde son id quand ce qu'il montre change.
Lime.Scroll = class {

	static positions = {};
	static positionsTop = {};

	static init() {

		const save = (node) => {

			if(node instanceof Element === false || node.id === '') {
				return;
			}

			if(node.scrollLeft > 0) {
				this.positions[node.id] = node.scrollLeft;
			}

			// Le haut se note aussi, sinon un retour en haut serait défait au rendu suivant
			if(node.hasAttribute('data-keep-scroll-top')) {
				this.positionsTop[node.id] = node.scrollTop;
			}

		};

		document.addEventListener('scroll', e => save(e.target), {capture: true, passive: true});

		// Un clic déclenche souvent le rendu : la position lue à ce moment est la
		// bonne, même si l'événement de défilement n'est pas passé.
		document.addEventListener('pointerdown', e => {
			for(let node = e.target; node instanceof Element; node = node.parentElement) {
				save(node);
			}
		}, {capture: true, passive: true});

	}

	static restore(node) {

		// Le bloc n'a pas toujours sa largeur définitive au moment du rendu (styles
		// ou contenu qui arrivent juste après) : on repose la position, puis on
		// revient à la frame suivante et un peu plus tard tant qu'elle n'a pas pris.
		const apply = (element) => {

			const position = element.hasAttribute('data-own-scroll-left') ? 0 : (this.positions[element.id] ?? 0);
			const positionTop = element.hasAttribute('data-keep-scroll-top') ? (this.positionsTop[element.id] ?? 0) : 0;

			if(position === 0 && positionTop === 0) {
				return;
			}

			const set = () => {

				if(element.isConnected === false) {
					return;
				}

				if(position > 0 && element.scrollLeft === 0 && element.scrollWidth > element.clientWidth) {
					element.scrollLeft = position;
				}

				if(positionTop > 0 && element.scrollTop === 0 && element.scrollHeight > element.clientHeight) {
					element.scrollTop = positionTop;
				}

			};

			set();
			requestAnimationFrame(set);
			setTimeout(set, 200);

		};

		if(node.id) {
			apply(node);
		}

		node.qsa('[id]', apply);

	}

}

Lime.History = class {

	static popped = null;
	static forceRefreshOnBack = false;
	static ignoreNextPopstate = 0;
	static popstatePromises = [];

	// La page chargée est déjà une entrée d'historique : elle porte l'horodatage
	// initial, et non 0. Sinon son défilement est enregistré sous la clé 0 alors
	// que le retour arrière le cherche sous l'horodatage initial — et la première
	// page consultée revenait toujours en haut.
	static initialTimestamp = new Date().getTime();
	static currentTimestamp = null;
	static previousTimestamp = null;

	static scrolls = [];

	static layers = [];

	static purgingLayers = false;
	static purgingResolve = null;


	static init() {

		this.currentTimestamp = this.initialTimestamp;
		this.scrolls[this.initialTimestamp] = window.scrollY;

		// Handles the navigation buttons in the browser
		this.popped = (
			'state' in history &&
			history.state !== null
		);

		const poppedInitialURL = location.href;

		window.onpopstate = e => {

			// Handle promise
			if(this.popstatePromises.length > 0) {
				this.popstatePromises.pop()();
			}

			// Ignore inital popstate that some browsers fire on page load
			const initial = (this.popped === false && location.href === poppedInitialURL);

			this.popped = true;

			if(initial) {
				return;
			}

			if(this.ignoreNextPopstate > 0) {
				this.ignoreNextPopstate--;
				return;
			}

			this.previousTimestamp = this.currentTimestamp;
			this.currentTimestamp = e.state ?? this.initialTimestamp;

			const move = (this.previousTimestamp === null || this.currentTimestamp < this.previousTimestamp) ? 'back' : 'forward';

			// Un retour arrière qui ferme une couche reste sur la page qui la porte : le rechargement que demande un panneau
			// rendu seul (`Lime.Panel.layer()`) n'attend que le retour qui le quitte lui-même. Lancé en même temps, il
			// couperait la requête de la couche, rendue comme une réponse invalide.
			if(move === 'back' && this.popLayerOnPopstate()) {

				if(this.purgingLayers) {
					this.purgeNextLayer();
				}

			} else if(move === 'back' && this.forceRefreshOnBack) {

				document.location.reload();

			} else {

				this.forceRefreshOnBack = false;

				if(this.previousTimestamp !== null) {
					this.saveScroll(this.previousTimestamp);
				}

				const url = location.href;
				const query = new Ajax.Navigation(document.body);

				query.headers.set('x-requested-history', this.currentTimestamp);

				query
					.url(url)
					.skipHistory()
					.fetch()
					.then(() => {
						document.body.dataset.context = url;
					});

			}


		};

	};

	static go(number) {

		return new Promise((resolve) => {

			this.popstatePromises.push(resolve);

			history.go(-1);

		});

	}

	static pushState(url) {

		this.previousTimestamp = this.currentTimestamp;
		this.currentTimestamp = new Date().getTime();

		this.saveScroll(this.previousTimestamp);

		history.pushState(this.currentTimestamp, '', url);

	}

	static replaceState(url) {
		history.replaceState(history.state, '', url);
	}

	static saveScroll(state) {
		this.scrolls[state] = window.scrollY;
	}

	static restoreScroll(state) {

		const scroll = this.scrolls[state];

		if(scroll !== undefined) {
			window.scrollTo(0, scroll);
		}

	}

	static getElementsOfLayers() {
		return this.layers.map(layer => layer.element);
	}

	static pushLayer(element, onPop, pushUrl, backReload) {

		this.layers.push({
			id: element.id,
			element: element,
			onPop: onPop,
			isPushHistory: (pushUrl !== undefined),
			scrollY: window.scrollY,
			title: document.title,
			backReload: backReload
		});

		if(pushUrl !== undefined) {
			this.push(pushUrl);
		}

	};

	static popLayer(element) {

		for(let i = this.layers.length - 1; i >= 0; i--) {

			if(this.layers[i].element === element) {

				const layer = this.layers[i];
				this.layers.splice(i, 1);

				if(layer.isPushHistory) {

					this.ignoreNextPopstate++; // Simulate a history change
					return this.go(-1).then(() => this.removeLayer(layer));

				} else {
					this.removeLayer(layer);
				}

			}

		}

		return false;

	};

	static removeLayer(layer) {

		layer.onPop.call(this, false);
		window.scrollTo(0, layer.scrollY);
		document.title = layer.title;

		return true;

	}

	/*
	 * Remove layer after history back
	 */
	static popLayerOnPopstate() {

		if(this.layers.length === 0) {
			return false;
		} else {

			const layer = this.layers.pop();

			layer.onPop.call(this, true);
			window.scrollTo(0, layer.scrollY);
			document.title = layer.title;

			// Div lost, fully reloaded
			// Qui purge les couches rend lui-même ce qui vient après : recharger ici doublerait sa requête, ou écraserait la page qui arrive.
			if(
				this.purgingLayers === false &&
				this.layers.length > 0 &&
				this.layers[this.layers.length - 1].backReload &&
				layer.id === this.layers[this.layers.length - 1].id
			) {

				new Ajax.Query()
					.method('get')
					.waiter(parseInt(layer.element.style.zIndex) + 1, 0)
					.url(this.layers[this.layers.length - 1].backReload)
					.fetch();

			}

			return true;

		}

	};

	static purgeLayers() {

		this.purgingLayers = true;

		return new Promise(resolve => {

			this.purgingResolve = resolve;
			this.purgeNextLayer();

		});

	};

	static purgeNextLayer() {

		if(this.layers.length > 0) {

			this.go(-1);

		} else {

			this.purgingLayers = false;
			this.purgingResolve();

		}

	};

	static push(url) {
		Lime.History.pushState(url);
		this.pop();
	};

	static pop() {
		this.popped = true;
	}

};

Lime.Instruction = class {

	package;

	static methods = {};

	constructor(packageName) {

		this.package = packageName;

		if(Lime.Instruction.methods[this.package] === undefined) {
			Lime.Instruction.methods[this.package] = {};
		}

	}

	register(methodName, callback) {
		Lime.Instruction.methods[this.package][methodName] = callback;
		return this;
	}

	call(context, methodName, data) {

		const callback = Lime.Instruction.methods[this.package][methodName];

		if(callback === undefined) {
			throw "Method '"+ methodName +"' does not exist in package '"+ this.package +"'";
		}

		callback.call(context, ...data);

	}

}

document.delegateEventListener('click', '[data-dropdown]', function(e) {

	const hover = (isTouch() === false && this.dataset.dropdownHover !== undefined);

	if(hover && Lime.Dropdown.isHoverOnly(this) === false) {
		return;
	}

	// Pris en capture sur document, ce click ne va pas plus loin : ni les délégués posés après, ni les
	// écouteurs du bouton ou de ses parents. Pour agir à l'ouverture, écouter dropdownAfterShow.
	e.preventDefault();
	e.stopImmediatePropagation();

	// Un clic né du clavier a un `detail` nul
	const keyboard = (e.detail === 0);

	if(hover) {
		Lime.Dropdown.togglePin(this);
	} else {
		Lime.Dropdown.toggle(this, this.dataset.dropdown);
	}

	if(keyboard && Lime.Dropdown.isOpen(this)) {
		Lime.Dropdown.focusList(this);
	}

});


/**
 * Échap ferme d'abord ce qui est ouvert par-dessus l'écran, et seulement lui : un menu, ou ce qu'un composant
 * a inscrit ici (les boîtes de l'éditeur). Panneau, section ou fiche attendent l'appui suivant. Pris en
 * capture sur document, l'appui n'atteint aucun écouteur du document ni des éléments, ni à l'enfoncement, ni
 * au relâchement.
 */
Lime.Escape = class {

	// Chaque fermeture rend vrai si elle a fermé quelque chose, et la première qui le fait arrête les suivantes
	static closers = [() => Lime.Dropdown.closeEscape()];

	// Le relâchement qui suit un appui retenu est retenu aussi. Chaque appui repart de zéro : un relâchement
	// qui n'arrive pas au document (la fenêtre quittée touche enfoncée) retiendrait sinon l'appui suivant
	static escaping = false;

	static register(closer) {
		this.closers.push(closer);
	};

	static keydown(e) {

		this.escaping = false;

		if(
			e.key !== 'Escape' || (
				this.closers.some(closer => closer()) === false &&
				this.closeSheet() === false
			)
		) {
			return;
		}

		e.preventDefault();
		e.stopImmediatePropagation();

		this.escaping = true;

	};

	// La feuille ouverte à côté de la fenêtre du dernier panneau (util-sheet-beside-lg-up, component.css) se ferme après
	// ce que les composants ont inscrit, qui s'ouvre en elle ou par-dessus, et avant le panneau. La croix de sa tête
	// porte la fermeture de qui l'a ouverte, que l'appui reprend.
	static closeSheet() {

		const panels = qsa('.panel.open:not(.closing)');
		const close = panels[panels.length - 1]?.qs('.util-sheet-beside-lg-up:not([hidden]) .util-sheet-head .util-sheet-close') ?? null;

		if(close === null) {
			return false;
		}

		close.click();

		return true;

	};

	static keyup(e) {

		if(e.key !== 'Escape' || this.escaping === false) {
			return;
		}

		e.stopImmediatePropagation();

		this.escaping = false;

	};

};

document.addEventListener('keydown', e => Lime.Escape.keydown(e), true);
document.addEventListener('keyup', e => Lime.Escape.keyup(e), true);

document.addEventListener('keyup', (e) => {
	Lime.Panel.closeEscape(e);
});

// Un appui sur le voile ferme son panneau. Au bureau, le voile ne capte pas la souris (lime.css) : l'appui à côté de
// la fenêtre a pour cible le panneau lui-même, et un appui sur sa barre de défilement n'émet pas de click. Un panneau
// dont la feuille retire le voile règle lui-même sa fermeture. Au bureau, les 3 rem de droite de l'écran ne ferment
// pas : qui vise la barre de défilement et la manque de peu garde son panneau. Seul un appui commencé là où il se
// relâche ferme : une sélection de texte commencée dans la fenêtre et relâchée à côté émet un click sur leur ancêtre
// commun, le panneau.
let panelPointerDownTarget = null;

document.addEventListener('pointerdown', (e) => {
	panelPointerDownTarget = e.target;
}, {capture: true});

document.addEventListener('click', (e) => {

	if(e.target instanceof Element === false) {
		return;
	}

	if(e.target !== panelPointerDownTarget) {
		return;
	}

	if(e.target.matches('.panel-backdrop')) {
		Lime.Panel.closeBackdrop(e.target.parentElement);
		return;
	}

	if(e.target.matches('.panel.open') === false) {
		return;
	}

	const rem = parseFloat(getComputedStyle(document.documentElement).fontSize);

	if(e.clientX > window.innerWidth - 3 * rem) {
		return;
	}

	const backdrop = e.target.qs(':scope > .panel-backdrop');

	if(backdrop !== null && getComputedStyle(backdrop).display !== 'none') {
		Lime.Panel.closeBackdrop(e.target);
	}

}, {capture: true});

// Les variables d'une marque dont la teinte est une donnée saisie, comme \util\ColorUi::getBadgeStyle() les
// pose côté serveur, dont le commentaire dit le calcul : les deux se changent ensemble.
// setProperty() ne pose qu'une valeur, et ignore celle qui n'en est pas une : la teinte n'a pas besoin du
// filtre du PHP, qui l'écrit dans un attribut style.
function setBadgeTint(node, color) {

	node.style.setProperty('--badge-tint', color);

	const match = /^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec(color);

	if(match === null) {
		return;
	}

	const toLinear = value => {
		value /= 255;
		return value <= 0.03928 ? value / 12.92 : Math.pow((value + 0.055) / 1.055, 2.4);
	};

	const fromLinear = value => {
		value = value <= 0.0031308 ? value * 12.92 : 1.055 * Math.pow(value, 1 / 2.4) - 0.055;
		return Math.round(Math.max(0, Math.min(1, value)) * 255);
	};

	const getLuminance = rgb => 0.2126 * toLinear(rgb[0]) + 0.7152 * toLinear(rgb[1]) + 0.0722 * toLinear(rgb[2]);

	const darkenUntil = (rgb, luminanceBackground, ratio) => {

		const luminance = getLuminance(rgb);
		const luminanceTarget = (luminanceBackground + 0.05) / ratio - 0.05;

		if(luminance <= luminanceTarget) {
			return rgb;
		}

		let rgbDark = rgb.map(value => fromLinear(toLinear(value) * luminanceTarget / luminance));

		while((luminanceBackground + 0.05) / (getLuminance(rgbDark) + 0.05) < ratio) {
			rgbDark = rgbDark.map(value => Math.max(0, value - 1));
		}

		return rgbDark;

	};

	const format = rgb => '#'+ rgb.map(value => value.toString(16).padStart(2, '0').toUpperCase()).join('');

	const rgb = match.slice(1).map(value => parseInt(value, 16));
	const rgbEdge = darkenUntil(rgb, 1, 3);
	const rgbBackground = rgbEdge.map(value => Math.floor(value * 0.14 + 255 * 0.86));
	const rgbInk = darkenUntil(rgb.map(value => Math.round(value * 0.66)), getLuminance(rgbBackground), 4.5);

	node.style.setProperty('--badge-ink', format(rgbInk));
	node.style.setProperty('--badge-edge', format(rgbEdge));

}
