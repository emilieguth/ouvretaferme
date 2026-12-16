const Ajax = {

}

Ajax.Query = class {

	context;
	headers;
	locked;

	fetchMethod = 'POST';
	fetchUrl;
	fetchBody;
	fetchDownload = null;
	lockScope = '';
	upgradeSuccess = '';

	fetchTimeout = null;
	expired = false;

	status = null;

	triggerNode;

	static elementsLocked = { };

	isWaiter = null;
	requestedWith = 'query';

	constructor(context) {

		this.context = context || null;
		this.triggerNode = this.context;

		this.headers = new Headers();

		// Sans cet en-tête, le serveur rend un échec en texte brut et non en instructions de Lime.Alert :
		// une requête fetch écrite à la main ne l'a pas.
		this.headers.set('x-requested-with', 'ajax');

		Ajax.Asset.pushVersionHeader(this.headers);
		Ajax.Tab.pushHeader(this.headers);

		if(this.context !== null) {

			this.locked = true;

			let origin = this.context.getAttribute('data-ajax-origin');

			if(origin !== null) {
				this.headers.set('x-requested-origin', origin);
			}

			const timeout = this.context.getAttribute('data-ajax-timeout');

			if(timeout !== null) {
				this.timeout(parseInt(timeout));
			}

		} else {
			this.locked = false;
		}

	};

	method(method) {
		this.fetchMethod = method;
		return this;
	};

	url(url) {
		this.fetchUrl = url;
		return this;
	};

	download(fileName) {
		this.fetchDownload = fileName;
		return this;
	};

	trigger(node) {
		this.triggerNode = node;
		return this;
	};

	lockAs(scope) {
		this.lockScope = scope;
		return this;
	};

	/**
	 * Abandonne la requête restée sans réponse après `ms` millisecondes, qui échoue alors comme une coupure : sans
	 * délai, un bouton qui attend une réponse qui ne vient pas reste en attente sans rien dire. L'appelant dit son
	 * propre message dans son ko(), comme SellingMarketNetwork, et y lit `expired` pour séparer le délai d'une autre
	 * coupure. Seule la requête partie par fetch est bornée : un envoi de fichier par xmlHttpRequest() attend sans
	 * délai.
	 */
	timeout(ms) {
		this.fetchTimeout = ms;
		return this;
	};

	// AbortSignal.timeout() manque avant Safari 16 : un iPad resté en iPadOS 15 abandonne par un minuteur, sous le
	// même nom d'erreur
	getTimeoutSignal() {

		if(typeof AbortSignal.timeout === 'function') {
			return AbortSignal.timeout(this.fetchTimeout);
		}

		const controller = new AbortController();
		setTimeout(() => controller.abort(new DOMException('', 'TimeoutError')), this.fetchTimeout);

		return controller.signal;

	};

	getFileNameFromResponse(response) {

		const disposition = response.headers.get('content-disposition') ?? '';

		const encoded = disposition.match(/filename\*=UTF-8''([^;]+)/i);

		if(encoded !== null) {
			return decodeURIComponent(encoded[1]);
		}

		const fileName = disposition.match(/filename="([^"]+)"/);

		return fileName === null ? '' : fileName[1];

	};

	body(body) {

		if(body instanceof URLSearchParams || body instanceof FormData) {
			this.fetchBody = body;
		} else if(body) {
			this.fetchBody = this.getBodyFromObject(body);
		}

		return this;
	};

	/**
	 * Un FormData part en multipart/form-data, dont PHP lit le corps avant la première ligne de
	 * l'application. Ce format ne sert qu'à porter un fichier : sans fichier, le corps part en
	 * urlencoded, que PHP range dans $_POST à l'identique, notation en tableau comprise. La
	 * conversion se fait à l'envoi et non dans body(), pour garder ce qu'un appelant ajoute au
	 * FormData après le lui avoir passé.
	 */
	getFetchBody() {

		if(
			this.fetchBody instanceof FormData &&
			Array.from(this.fetchBody.values()).every(value => typeof value === 'string')
		) {
			return new URLSearchParams(this.fetchBody);
		}

		return this.fetchBody;

	};

	getBodyFromObject(body) {

		const params = new URLSearchParams();

		function createParam(basename, values) {

			if(values === null) {
				values = '';
			}

			if(typeof values === 'object') {
				Object.entries(values).forEach(([key, subValues]) => createParam(basename +'['+ key +']', subValues))
			} else if(typeof values === 'array') {
				values.forEach((key, subValues) => createParam(basename +'['+ key +']', subValues))
			} else {
				params.set(basename, values);
			}

		};

		Object.entries(body).forEach(([key, values]) => {
			createParam(key, values);
		});

		return params;

	};

	lock() {

		if(this.locked === false) {
			return;
		}

		const lockId = this.getLockId();

		// Check for existing lock
		if(Ajax.Query.elementsLocked[lockId] !== undefined) {
			throw 'LOCK_FAILED';
		}

		// Lock
		Ajax.Query.elementsLocked[lockId] = setTimeout(() => this.unlock(), 5000);

		this.context.qsa('[type="submit"]', node => node.setAttribute('disabled', 'disabled'));

		return true;

	};

	unlock() {

		if(this.locked === false) {
			return;
		}

		const lockId = this.getLockId();

		if(typeof Ajax.Query.elementsLocked[lockId] === 'undefined') {
			return false;
		}

		clearTimeout(Ajax.Query.elementsLocked[lockId]);
		Ajax.Query.elementsLocked[lockId] = undefined;

		this.context.qsa('[type="submit"]', node => node.removeAttribute('disabled'));

		return true;

	};

	fetch() {

		const settings = {
			method: this.fetchMethod,
			headers: this.headers,
		};

		// L'API fetch lève une TypeError sur une requête GET qui porte un corps : ses paramètres passent par l'URL.
		if(this.fetchBody) {
			settings.body = this.getFetchBody();
		}

		if(this.fetchTimeout !== null) {
			settings.signal = this.getTimeoutSignal();
		}

		this.lock();

		this.status = null;
		this.expired = false;

		this.dispatch('ajaxBeforeFetch', {
			method: this.fetchMethod.toUpperCase()
		});

		return new Promise((resolve, reject) => {

			fetch(this.fetchUrl, settings).then(response => {

				this.unlock();

				Ajax.Tab.pull(response.headers.get('x-session-tab'));

				this.status = response.status;

				if(response.ok) {

					// Un téléchargement refusé répond par les instructions d'une FailAction, pas par un fichier.
					if(this.fetchDownload !== null && (response.headers.get('content-type') ?? '').startsWith('application/json') === false) {

						const fileName = this.fetchDownload || this.getFileNameFromResponse(response);

						response
							.blob()
							.then( blob => {

								if(this.context) {
									Lime.Alert.hideErrors(this.context);
								}

								const url = URL.createObjectURL(blob);
								const a = document.createElement("a");
								a.href = url;
								a.download = fileName;

								document.body.appendChild(a);

								a.click();

								URL.revokeObjectURL(url);
								document.body.removeChild(a);

								this.dispatch('ajaxAfterFetch', {
									failed: false
								});

								resolve(blob);

							}, () => this.ko('', reject));

					} else {

						response
							.text()
							.then(text => this.ok(text, resolve, reject), () => this.ko('', reject));

					}

				} else {

					response
						.text()
						.then(text => this.ko(text, reject), () => this.ko('', reject));

				}

			}, error => {

				// Posé avant unlock(), qu'une classe fille peut retenir au délai. Le signal ne s'abandonne qu'au délai : il
				// le dit aussi pour un navigateur qui rejette sans en rendre la raison
				this.expired = (error.name === 'TimeoutError' || settings.signal?.aborted === true);

				this.unlock();
				this.ko('', reject);

			});

		});

	};

	xmlHttpRequest(callback) {

		return new Promise((resolve, reject) => {

			this.lock();

			this.status = null;

			this.dispatch('ajaxBeforeFetch', {
				method: this.fetchMethod.toUpperCase()
			});

			const xhr = new window.XMLHttpRequest();

			xhr.open(this.fetchMethod, this.fetchUrl, true);

			this.headers.forEach((value, name) => {
				xhr.setRequestHeader(name, value);
			});

			if(callback) {
				callback.call(this, xhr);
			}

			xhr.addEventListener('readystatechange', () => {

				if(xhr.readyState !== 4) {
					return;
				}

				this.unlock();

				Ajax.Tab.pull(xhr.getResponseHeader('x-session-tab'));

				if(xhr.status !== 0) {
					this.status = xhr.status;
				}

				if(xhr.status === 200) {
					this.ok(xhr.responseText, resolve, reject);
				} else {
					this.ko(xhr.responseText, reject);
				}

			});

			xhr.addEventListener('abort', () => {
				this.unlock();
				this.ko('', reject);
			});

			xhr.addEventListener('error', () => {
				this.unlock();
				this.ko('', reject);
			});

			xhr.addEventListener('timeout', () => {
				this.unlock();
				this.ko('', reject);
			});

			xhr.send(this.getFetchBody());

		});

	};

	ok(text, resolve, reject) {

		let json;

		try {
			json = JSON.parse(text);
		} catch(e) {
			this.ko(text, reject);
			return;
		}

		// Les erreurs affichées ne s'effacent que sur une réponse lisible : après un échec, elles restent
		// ce que l'utilisateur a de plus juste à corriger.
		if(this.context) {
			Lime.Alert.hideErrors(this.context);
		}

		Promise.resolve()
			.then(() => this.loadAssets(json))
			.then(() => this.renderOk(json))
			.then(errors => {

				this.done(json);

				this.dispatch('ajaxAfterFetch', {
					failed: errors
				});

				resolve(json);

			})
			.catch(error => this.afterRenderError(error));

	};

	ko(text, reject) {

		this.renderKo(text)
			.then(() => {
				this.failed(text);

				this.dispatch('ajaxAfterFetch', {
					failed: true
				});

				reject(text);
			})
			.catch(error => this.afterRenderError(error));

	};

	afterRenderError(error) {

		// Des ressources refusées font échouer la réponse avant renderOk(), qui aurait retiré le sablier
		if(this.isWaiter) {
			this.hideWaiter();
		}

		this.dispatch('ajaxAfterFetch', {
			failed: true
		});

		throw error;

	};

	done(json) {

	};

	// Une réponse peut remplacer l'élément cliqué : détaché, il ne fait plus remonter l'événement jusqu'au
	// document, d'où l'élément porté aussi par le détail.
	dispatch(name, detail) {

		const target = (this.triggerNode && this.triggerNode.isConnected) ? this.triggerNode : document;

		target.dispatchEvent(new CustomEvent(name, {
			bubbles: true,
			detail: {...detail, trigger: this.triggerNode}
		}));

	};

	failed(text) {

	};

	// A query that is not a navigation is answered with instructions and not with a page: sending the
	// window to its URL would display raw JSON, so the page it was fired from is reloaded instead.
	// The instructions of the response that asked for this query are lost with the page, so a success
	// message travels in the address, read again by the page that loads.
	upgrade() {

		if(this.upgradeSuccess === '') {
			window.location.reload();
		} else {
			window.location.replace(location.href.setArgument('success', this.upgradeSuccess));
		}

	};

	successOnUpgrade(success) {
		this.upgradeSuccess = success;
		return this;
	};

	loadAssets(json) {

		if(json.__assets === undefined) {
			return Promise.resolve();
		}

		const assets = new Ajax.Asset(json.__assets);

		if(
			this.fetchMethod.toUpperCase() === 'GET' &&
			assets.isLastVersion() === false
		) {
			this.upgrade();

			// La page part : la réponse n'est pas rendue. Une navigation rendue ici inscrirait son adresse dans
			// l'historique avant le rechargement à la même adresse, et le retour arrière d'une croix retomberait
			// sur la page qu'elle ferme.
			return new Promise(() => {});

		}

		return assets.getPromises().then(() => {

			if(json.__assets.jsCode) {
				evalScope(document.body, json.__assets.jsCode);
			}

			if(json.__assets.cssCode) {
				document.head.insertAdjacentHTML('beforeend', '<style>'+ json.__assets.cssCode +'</style>');
			}

		});

	};

	renderOk(json) {

		return new Promise(resolve => {

			if(this.isWaiter) {
				this.hideWaiter();
			}

			const errors = new Ajax.Instruction(json, this.requestedWith, this.context).render();

			if(typeof Dev !== 'undefined') {
				Dev.hideError();
			}

			resolve(errors);

		});

	};

	renderKo(text) {

		if(this.isWaiter) {
			this.hideWaiter();
		}

		return new Promise(resolve => {

			if(typeof Dev !== 'undefined') {
				Dev.showError('<h4>AJAX query to '+ this.fetchUrl +' expected a valid JSON response</h4><hr/>'+ text);
			}

			resolve();

		});

	};

	getLockId() {

		if(this.context.hasAttribute('data-lock') === false) {
			this.context.setAttribute('data-lock', Date.now());
		}

		return this.context.getAttribute('data-lock') + this.lockScope;

	}

	waiter(zIndex, delay) {

		this.isWaiter = 'waiter-'+ new Date().getTime();

		setTimeout(() => {

			if(this.isWaiter !== null) {
				this.showWaiter(zIndex);
			}

		}, delay);

		return this;

	};

	showWaiter(zIndex) {

		document.body.insertAdjacentHTML('beforeend', '<div id="'+ this.isWaiter +'" class="waiter" style="z-index: '+ zIndex +'">'+ Lime.Asset.icon('hourglass-top') +'</div>');

	};

	hideWaiter() {

		qs('#'+ this.isWaiter, node => {

			node.style.opacity = 0;

			setTimeout(() => node.remove(), 200);

		});

		this.isWaiter = null;

	}

}

/*
 * Locking for ajax queries
 */
window.onerror = function(message) {

	if(message.indexOf('LOCK_FAILED') !== -1) {
		return true;
	} else {
		return false;
	}

};

Ajax.Navigation = class extends Ajax.Query {

	fetchMethod = 'GET';

	isPurgeLayers = false;
	isPushHistory = true;

	requestedWith = 'navigation';

	constructor(context) {

		document.dispatchEvent(new CustomEvent('navigationStart'));

		super(context);

	}

	upgrade() {
		window.location.href = this.fetchUrl;
	};

	url(url) {

		if(url.substring(0, 1) === '/') {
			url = window.location.origin + url;
		}

		if(Ajax.Navigation.isUrlValid(url) === false) {
			throw 'Invalid URL';
		}

		return super.url(url);

	}

	static isUrlValid(url) {

		if(
			typeof url !== 'string' ||
			(url.startsWith('/') === false && url.startsWith(window.location.origin) === false)
		) {
			return false;
		}

		// Le préfixe ne suffit pas : https://hote%2eautre.example/ commence par l'origine et se résout
		// sur un autre hôte, comme //autre.example/ commence par « / ». Seule l'adresse résolue le dit.
		try {
			return new URL(url, window.location.href).origin === window.location.origin;
		} catch(e) {
			return false;
		}

	};

	renderOk(json) {

		return new Promise((resolve, reject) => {

			// Clean layers ?
			if(json.__context === 'new') {
				this.isPurgeLayers = true;
			}

			const promise = this.isPurgeLayers ?
				Lime.History.purgeLayers() :
				Promise.resolve()

			// Un envoi refusé ne rend que ses erreurs : la page reste où elle est, et le champ en faute a déjà été
			// ramené dans la vue par Lime.Alert.revealError()
			const isOnlyErrors = (
				json.__instructions?.length === 1 &&
				json.__instructions[0][0] === 'js' &&
				json.__instructions[0][1].length === 1 &&
				json.__instructions[0][1][0][0] === 'errors'
			);

			promise.then(() => {

				Lime.Alert.hideStaticErrors();

				if(json.__context === 'new') {

					Lime.Dropdown.purge();
					Lime.Panel.purge();

					if(document.activeElement !== document.body) {
						document.activeElement.blur();
					}

					document.dispatchEvent(new CustomEvent('navigation.sleep'));

				}

				const url = this.fetchUrl;

				if(this.isPushHistory) {

					if(json.__panel !== undefined) {

						// Cas particulier : on recharge un panel précédemment chargé
						// Dans ce cas, pas de push sur l'historique
						if(qs('#'+ json.__panel +'.open') !== null) {

							Lime.History.replaceState(url);

							// Traité du coup comme une simple requête ajax
							this.requestedWith = 'query';

						}

					} else {

						if(isOnlyErrors === false) {

							Lime.History.push(url);

							if(json.__context === 'new') {
								document.body.dataset.context = url;
							}

						}

					}

				}

				return super.renderOk(json).then(status => {

					if(url.indexOf('#') !== -1) {
						qs(url.substring(url.indexOf('#')), node => node.scrollIntoView());
					}

					if(this.headers.get('x-requested-history') !== null) {
						Lime.History.restoreScroll(this.headers.get('x-requested-history'));
					} else if(isOnlyErrors === false) {

						qs('.panel.open .panel-dialog', node => {
							node.scrollIntoView(true);
						});

					}

					if(json.__context === 'new') {
						document.dispatchEvent(new CustomEvent('navigation.wakeup'));
					}

					resolve(status);

				});

			}).catch(reject);

		});

	};

	skipHistory() {
		this.isPushHistory = false;
		this.headers.set('x-history', 'skip');
		return this;
	};

	// L'adresse change, pas l'endroit de la page : le serveur ne remet pas le défilement à zéro
	// sous cet en-tête (`buildAjaxScroll()`), et renderOk() repose celui de la réception. Il l'emporte
	// donc sur une ancre et sur le défilement d'un panneau : ni l'un ni l'autre ne se demande avec.
	keepScroll() {
		Lime.History.saveScroll(Lime.History.currentTimestamp);
		this.headers.set('x-requested-history', Lime.History.currentTimestamp);
		return this;
	};

	purgeLayers(value) {
		this.isPurgeLayers = value;
		return this;
	};

}

Ajax.Instruction = class {

	json;
	context;
	requestedWith;

	initialScrollY = window.scrollY;

	errors;

	constructor(json, requestedWith, context) {
		this.json = json;
		this.requestedWith = requestedWith;
		this.context = context;
	}

	/**
	 * Les refus d'une réponse, `[nom, message, champ]` chacun (`FailWatch::format()`), que pose `Instruction::errors()`,
	 * par la `FailAction` ou par une vue. La promesse d'`Ajax.Query` se résout aussi sur un refus, avec la seule réponse :
	 * un script qui doit savoir si son geste a été refusé le lit ici, jamais dans `__instructions`, dont la forme
	 * appartient au cadriciel. Une réponse absente, comme celle d'un envoi qu'une file a sauté, n'en porte aucun.
	 */
	static getErrors(json) {

		return (json?.__instructions ?? [])
			.filter(([type]) => type === 'js')
			.flatMap(([, instructions]) => instructions)
			.filter(([name]) => name === 'errors')
			.flatMap(([, [errors]]) => errors);

	}

	static isRefused(json) {
		return Ajax.Instruction.getErrors(json).length > 0;
	}

	render() {

		this.errors = false;

		if(this.json.__redirect) {
			this.renderRedirect(this.json.__instructions, this.json.__redirect);
		} else {
			this.renderInstructions(this.json.__instructions);
		}

		return this.errors;

	};

	renderRedirect(__instructions, __redirect) {

		__redirect.forEach((redirect) => {

			let mode, url, data;
			[mode, url, ...data] = redirect;

			switch(mode) {

				case 'ajaxNavigation' : {

					let purgeLayers;
					[purgeLayers] = data;

					const query = new Ajax.Navigation();

					query
						.purgeLayers(purgeLayers)
						.url(url)
						.fetch()
						.then(() => this.renderInstructions(__instructions));

				}
					break;

				case 'ajaxReload' :

					let layer, purgeLayers, success;
					[layer, purgeLayers, success] = data;

					// Un panneau rendu seul (adresse directe, F5, lien d'e-mail) n'a pas de page dessous : purgé puis
					// redemandé, il revenait sans son contexte, et le fermer laissait une page vide au lieu de revenir
					// en arrière. Seul ouvert, il se recharge donc comme une couche.
					if(qsa('.panel.open').length === 1 && qs('.panel.open[data-context="new"]') !== null) {
						layer = true;
						purgeLayers = false;
					}

					// La page se recharge parce que le geste a réussi : le refus qu'un geste précédent a laissé dans le
					// bandeau ne dit plus rien de ce qu'elle montre, et tombe comme à une navigation. Rien d'autre ne le
					// retire, le lien qui a porté ce geste étant le contexte de sa requête et non la page.
					if(layer === false) {
						Lime.Alert.hideStaticErrors();
					}

					const query = new Ajax.Query().successOnUpgrade(success);

					if(layer === false && purgeLayers === false) {

						query.headers.set('x-requested-context', 'reuse');

					} else {

						Lime.History.saveScroll(Lime.History.currentTimestamp);
						query.headers.set('x-requested-history', Lime.History.currentTimestamp);

					}

					if(purgeLayers) {
						Lime.Dropdown.purge();
						Lime.Panel.purge();
					}

					const promise = purgeLayers ?
						Lime.History.purgeLayers() :
						Promise.resolve();

					promise.then(() => {

						query
							.method('get')
							.url(layer ? location.href : document.body.dataset.context)
							.fetch()
							.then(() => this.renderInstructions(__instructions));

					});

					break;

				case 'http' :

					let queryStringAppend, mode;
					[queryStringAppend, mode] = data;

					// Redirect handling
					if(url === null) {
						url = location.href;
					}

					if(queryStringAppend !== '') {

						if(url.includes('?')) {
							url += '&';
						} else {
							url += '?';
						}

						url += queryStringAppend;

					}

					switch(mode) {

						case 'assign' :
							this.renderInstructions(__instructions);
							location.assign(url);
							break;

						case 'replace' :
							this.renderInstructions(__instructions);
							location.replace(url);
							break;

						default :
							throw 'Invalid mode "'+ mode +'"';

					}

					break;

			}

		});

	};

	renderInstructions(__instructions) {

		if(!__instructions) {
			return;
		}

		this.announceVanish(__instructions);

		const loop = (key) => {

			if(key === __instructions.length) {
				return;
			}

			let type, instructions, promise;

			[type, ...instructions] = __instructions[key];

			switch(type) {

				case 'package' :
					this.renderPackageInstructions(...instructions);
					break;

				case 'js' : {
					let about;
					[about] = instructions;
					promise = this.renderWindowInstructions(about);
				}
					break;

				case 'qs' : {
					let about, selector;
					[selector, about] = instructions;
					qs(selector, node => this.renderQuerySelectorInstructions(node, about))
				}
					break;

				case 'qsa' : {
					let about, selector;
					[selector, about] = instructions;
					qsa(selector, node => this.renderQuerySelectorInstructions(node, about))
				}
					break;

			}

			if(promise instanceof Promise) {

				promise.then(() => {
					loop(key + 1);
				});

			} else {
				loop(key + 1);
			}

		}

		loop(0);

	}

	// Tous les nœuds sont annoncés avant la première instruction : après un premier retrait, la page reflue et ses voisins ne se mesurent plus là où ils étaient.
	announceVanish(__instructions) {

		__instructions.forEach(([type, selector, about]) => {

			if(type !== 'qs' && type !== 'qsa') {
				return;
			}

			if(about.some(([name, data]) => name === 'remove' && data[0].vanish === true)) {
				(type === 'qs' ? qs : qsa)(selector, node => node.dispatchEvent(new CustomEvent('ajaxVanish', {bubbles: true})));
			}

		});

	};

	renderPackageInstructions(packageName, instructions) {

		const object = new Lime.Instruction(packageName);

		instructions.forEach(([methodName, data]) => {
			object.call(this, methodName, data);
		});

	}

	renderWindowInstructions(instructions) {

		return new Promise(resolve => {

			const loop = (key) => {

				if(key === instructions.length) {
					resolve();
					return;
				}

				const promise = this.renderWindowInstruction(...instructions[key]);

				if(promise instanceof Promise) {

					promise.then(() => {
						loop(key + 1);
					});

				} else {
					loop(key + 1);
				}

			}

			loop(0);

		})

	}

	renderWindowInstruction(name, data) {

		switch(name) {

			case 'ajax' :

				let method, url, body;
				[method, url, body] = data;

				const ajax = new Ajax.Query(document.body);

				if(method !== 'GET') {
					ajax.body(body);
				}

				ajax
					.method(method)
					.url(url)
					.fetch();

				return;

			case 'success' :
				this.showSuccess(...data);
				return;

			case 'toast' :
				Lime.Alert.showToast(data[0]);
				return;

			case 'errors' :
				this.errors = true;
				this.showErrors(...data);
				return;

			case 'highlight' :
				document.dispatchEvent(new CustomEvent('ajaxHighlight', {
					detail: {selectors: data[0]}
				}));
				return;

			case 'purgeLayers' :
				return Lime.History.purgeLayers();

			case 'pushPanel' : {

					const panel = Lime.Panel.render(data[0], this.context);
					if(data[0].layer) {
						Lime.Panel.layer(panel, this.requestedWith);
					}

				}
				return;

			case 'showPanel' :
				qs(data[0], node => Lime.Panel.show(node));
				return;

			case 'closePanel' :
				qs(data[0], node => Lime.Panel.close(node));
				return;

			case 'closeDropdown' :
				qs(data[0], node => Lime.Dropdown.close(node));
				return;

			case 'closeDropdowns' :
				Lime.Dropdown.purge();
				return;

			case 'pushHistory' :
				// push() et non pushState() : sans pop(), le premier retour vers la page chargée est pris
				// pour le popstate initial de certains navigateurs et ignoré (Lime.History.init()).
				Lime.History.push(data[0]);
				return;

			case 'replaceHistory' :
				Lime.History.replaceState(data[0]);
				return;

			case 'location' :
				window.location = data[0];
				return;

			case 'parentLocation' :
				window.parent.location = data[0];
				return;

			case 'eval' :
				evalScope(document.body, data[0]);
				return;

			case 'updateHistory' :
				history.updateArgument(...data);
				return;

			case 'moveHistory' :
				return Lime.History.go(...data);


		}

	}

	showSuccess(success) {
		Lime.Alert.showStaticSuccess(success);
	};

	showErrors(errors) {
		Lime.Alert.showErrors(this.context, errors);
	};

	renderQuerySelectorInstructions(node, instructions) {

		instructions.forEach(([name, data]) => {

			switch(name) {

				case 'focus' :
					setTimeout(() => node.focus(), 100);
					break;

				case 'hide' :
					node.hide();
					break;

				case 'removeHide' :
					node.removeHide();
					break;

				case 'toggle' :
					node.toggle();
					break;

				case 'toggleSwitch' :
					node.toggleSwitch();
					let property, values;
					[property, values] = data;
					if(
						property !== null &&
						values.length === 2
					) {

						const test = (value) => {
							if(value === true) {
								return '1';
							} else if(value === false) {
								return '0';
							} else {
								return value;
							}
						};

						node.setAttribute(property, node.getAttribute(property) === test(values[0]) ? test(values[1]) : test(values[0]));

					}
					break;

				case 'switchOn' :
					node.switchOn();
					break;

				case 'switchOff' :
					node.switchOff();
					break;

				case 'outerHtml' : {

					const [html, options] = data;

					const replacement = node.renderOuter(html);

					if(options?.highlight && replacement instanceof Element) {
						replacement.dispatchEvent(new CustomEvent('ajaxHighlight', {bubbles: true}));
					}

				}
					break;

				case 'innerHtml' :
					node.renderInner(...data);
					break;

				case 'replacePanel' :
					qs('#'+ data.id, panel => Lime.Panel.paint(panel, data));
					break;

				case 'insertAdjacentHtml' :
					node.renderAdjacentHTML(...data);
					break;

				case 'value' :
					node.value = data[0];
					break;

				case 'setAttribute' :
					node.setAttribute(...data)
					break;

				case 'removeAttribute' :
					node.removeAttribute(...data)
					break;

				case 'style' :
					let styles;
					[styles] = data;
					Object.entries(styles).forEach(([name, value]) => node.style[name] = value);
					break;

				case 'scrollTo' :
					let block, behavior;
					[block, behavior] = data;

					setTimeout(() => {
						node.scrollIntoView({
							behavior: behavior,
							block: block
						})
					}, 200);

					break;

				case 'remove' :

					let options;
					[options] = data;

					const remove = () => {

						switch(options.mode) {

							case 'slideUp' :
								node.slideUp({
									done: () => node.remove()
								});
								break;

							case 'fadeOut' :
								node.fadeOut({
									done: () => node.remove()
								});
								break;

							case 'fadeOutSlideUp' :
								node.fadeOut({
									duration: 0.25,
									done: () => node.slideUp({
										duration: 0.25,
										done: () => node.remove()
									})
								});
								break;

							default :
								node.remove();
								break;

						}

					};

					if(options.delay !== undefined) {
						setTimeout(remove, options.delay);
					} else {
						remove();
					}

					break;

				case 'addClass' :

				function addClass() {

					node.classList.add(data[0]);

					if(data[1].lifetime !== undefined) {
						setTimeout(function() {
							node.classList.remove(data[0]);
						}, data[1].lifetime);
					}

				};

					if(data[1].delay !== undefined) {
						setTimeout(function() {
							addClass();
						}, data[1].delay);
					} else {
						addClass();
					}

					break;

				case 'removeClass' :

				function removeClass() {

					node.classList.remove(data[0]);

					if(data[1].lifetime !== undefined) {
						setTimeout(function() {
							node.classList.add(data[0]);
						}, data[1].lifetime);
					}

				};

					if(data[1].delay !== undefined) {
						setTimeout(function() {
							removeClass();
						}, data[1].delay);
					} else {
						removeClass();
					}

					break;

			}

		});

	};

}

Ajax.Asset = class {

	assets;

	static version;
	static loaded = [];

	constructor(assets) {
		this.assets = assets;
	}

	static pushVersionHeader(headers) {

		try {
			headers.set('x-asset-version', this.getVersion());
		} catch(e) {
		}

	}

	static getVersion() {

		if(this.version === undefined) {
			throw "Undefined version";
		}

		return this.version;

	}

	isLastVersion() {
		return (Ajax.Asset.version === this.assets.version);
	}

	getPromises() {

		const promises = [].concat(
			this.js(),
			this.css()
		);

		return Promise.all(promises);

	};

	js() {

		return this.load('js', this.assets.js, function(type, loadUrl) {

			return new Promise(resolve => {

				let node = document.createElement('script');
				node.setAttribute('type', 'text/javascript');
				node.setAttribute('src', loadUrl);

				// ⚠️ Un script créé en JS s'exécute par défaut dès qu'il est arrivé, donc dans
				// l'ordre des tailles et jamais dans celui de la déclaration : `share.js`
				// passait avant `onboarding.js` et `class … extends MainOnboarding` levait, ce
				// qui tuait tout le fichier et laissait son panneau vide. `async = false` sur un
				// script inséré par script rend l'exécution ordonnée sans sérialiser les
				// téléchargements, qui restent parallèles. La propriété et non l'attribut :
				// `setAttribute('async', 'false')` laisse l'attribut présent, donc asynchrone.
				node.async = false;

				node.onload = function() {
					setTimeout(() => resolve(), 10);
				};

				node.onerror = function() {
					console.log('Can not load: '+ loadUrl);
					resolve();
				};

				document.getElementsByTagName("head")[0].appendChild(node);


			});

		});

	};

	css() {

		return this.load('css', this.assets.css, function(type, loadUrl) {

			return new Promise(resolve => {

				let node = document.createElement('link');
				node.setAttribute('rel', 'stylesheet');
				node.setAttribute('type', 'text/css');
				node.setAttribute('href', loadUrl);
				node.setAttribute('async', 'true');

				node.onload = function() {
					setTimeout(() => resolve(), 10);
				};

				node.onerror = function() {
					console.log('Can not load: '+ loadUrl);
					resolve();
				};

				document.getElementsByTagName("head")[0].appendChild(node);

			});

		});

	};

	load(type, urls, callback) {

		let promises = [];
		let urlsToMinify = [];

		urls.forEach(url => {

			if(Ajax.Asset.loaded.indexOf(url) >= 0) {
				return;
			}

			if(this.assets.minify) {

				if(
					url.slice(0, 4) !== 'http' && // http:// urls are not minified
					url.slice(- type.length - 1) === '.'+ type // PHP built CSS are not minified
				) {

					// Constructs the list of min JS to retreive
					const explode = url.split('/').slice(2, url.split('/').length);
					const app = explode.shift();
					const appPackage = explode.shift();
					const basename = explode.join('/');

					if(app === undefined || appPackage === undefined || basename === undefined) {
						throw 'Invalid file "'+ url +'"';
					}

					const urlMin = app + '/' + appPackage + ':' + basename.substring(0, basename.length - type.length - 1);

					urlsToMinify.push(urlMin);

					Ajax.Asset.loaded.push(url);

				} else {

					Ajax.Asset.loaded.push(url);
					promises.push(callback(type, url +'?'+ Ajax.Asset.version));

					if(urlsToMinify.length > 0) {

						promises.push(this.minify(type, urlsToMinify, callback));
						urlsToMinify = [];

					}

				}

			} else {

				Ajax.Asset.loaded.push(url);
				promises.push(callback(type, url +'?'+ Ajax.Asset.version));

			}

		});

		if(urlsToMinify.length > 0) {
			promises.push(this.minify(type, urlsToMinify, callback));
		}

		return promises;

	};

	minify(type, urls, callback) {

		let hashFile = this.md5(urls.join('|')) +'.'+ type;
		return callback(type, '/minify/'+ Ajax.Asset.version +'/' + hashFile + '?m=' + urls.join(','));

	};

	/*
	 * A JavaScript implementation of the RSA Data Security, Inc. MD5 Message
	 * Digest Algorithm, as defined in RFC 1321.
	 * Copyright (C) Paul Johnston 1999 - 2000.
	 * Updated by Greg Holt 2000 - 2001.
	 * See http://pajhome.org.uk/site/legal.html for details.
	 */
	md5(str) {

		/*
		 * Convert a 32-bit number to a hex string with ls-byte first
		 */
		let hex_chr = "0123456789abcdef";
		let rhex = function(num) {
			str = "";
			for(let j = 0; j <= 3; j++)
				str += hex_chr.charAt((num >> (j * 8 + 4)) & 0x0F) +
					hex_chr.charAt((num >> (j * 8)) & 0x0F);
			return str;
		}

		/*
		 * Convert a string to a sequence of 16-word blocks, stored as an array.
		 * Append padding bits and the length, as described in the MD5 standard.
		 */
		let str2blks_MD5 = function(str) {
			let nblk = ((str.length + 8) >> 6) + 1;
			let blks = new Array(nblk * 16);
			for(let i = 0; i < nblk * 16; i++) blks[i] = 0;
			for(let i = 0; i < str.length; i++)
				blks[i >> 2] |= str.charCodeAt(i) << ((i % 4) * 8);
			blks[str.length >> 2] |= 0x80 << ((str.length % 4) * 8);
			blks[nblk * 16 - 2] = str.length * 8;
			return blks;
		}

		/*
		 * Add integers, wrapping at 2^32. This uses 16-bit operations internally
		 * to work around bugs in some JS interpreters.
		 */
		let add = function(x, y) {
			let lsw = (x & 0xFFFF) + (y & 0xFFFF);
			let msw = (x >> 16) + (y >> 16) + (lsw >> 16);
			return (msw << 16) | (lsw & 0xFFFF);
		}

		/*
		 * Bitwise rotate a 32-bit number to the left
		 */
		let rol = function(num, cnt) {
			return (num << cnt) | (num >>> (32 - cnt));
		}

		/*
		 * These functions implement the basic operation for each round of the
		 * algorithm.
		 */
		let cmn = function(q, a, b, x, s, t) {
			return add(rol(add(add(a, q), add(x, t)), s), b);
		}
		let ff = function(a, b, c, d, x, s, t) {
			return cmn((b & c) | ((~b) & d), a, b, x, s, t);
		}
		let gg = function(a, b, c, d, x, s, t) {
			return cmn((b & d) | (c & (~d)), a, b, x, s, t);
		}
		let hh = function(a, b, c, d, x, s, t) {
			return cmn(b ^ c ^ d, a, b, x, s, t);
		}
		let ii = function(a, b, c, d, x, s, t) {
			return cmn(c ^ (b | (~d)), a, b, x, s, t);
		}

		let x = str2blks_MD5(str);
		let a = 1732584193;
		let b = -271733879;
		let c = -1732584194;
		let d = 271733878;

		for(let i = 0; i < x.length; i += 16) {
			let olda = a;
			let oldb = b;
			let oldc = c;
			let oldd = d;

			a = ff(a, b, c, d, x[i + 0], 7, -680876936);
			d = ff(d, a, b, c, x[i + 1], 12, -389564586);
			c = ff(c, d, a, b, x[i + 2], 17, 606105819);
			b = ff(b, c, d, a, x[i + 3], 22, -1044525330);
			a = ff(a, b, c, d, x[i + 4], 7, -176418897);
			d = ff(d, a, b, c, x[i + 5], 12, 1200080426);
			c = ff(c, d, a, b, x[i + 6], 17, -1473231341);
			b = ff(b, c, d, a, x[i + 7], 22, -45705983);
			a = ff(a, b, c, d, x[i + 8], 7, 1770035416);
			d = ff(d, a, b, c, x[i + 9], 12, -1958414417);
			c = ff(c, d, a, b, x[i + 10], 17, -42063);
			b = ff(b, c, d, a, x[i + 11], 22, -1990404162);
			a = ff(a, b, c, d, x[i + 12], 7, 1804603682);
			d = ff(d, a, b, c, x[i + 13], 12, -40341101);
			c = ff(c, d, a, b, x[i + 14], 17, -1502002290);
			b = ff(b, c, d, a, x[i + 15], 22, 1236535329);

			a = gg(a, b, c, d, x[i + 1], 5, -165796510);
			d = gg(d, a, b, c, x[i + 6], 9, -1069501632);
			c = gg(c, d, a, b, x[i + 11], 14, 643717713);
			b = gg(b, c, d, a, x[i + 0], 20, -373897302);
			a = gg(a, b, c, d, x[i + 5], 5, -701558691);
			d = gg(d, a, b, c, x[i + 10], 9, 38016083);
			c = gg(c, d, a, b, x[i + 15], 14, -660478335);
			b = gg(b, c, d, a, x[i + 4], 20, -405537848);
			a = gg(a, b, c, d, x[i + 9], 5, 568446438);
			d = gg(d, a, b, c, x[i + 14], 9, -1019803690);
			c = gg(c, d, a, b, x[i + 3], 14, -187363961);
			b = gg(b, c, d, a, x[i + 8], 20, 1163531501);
			a = gg(a, b, c, d, x[i + 13], 5, -1444681467);
			d = gg(d, a, b, c, x[i + 2], 9, -51403784);
			c = gg(c, d, a, b, x[i + 7], 14, 1735328473);
			b = gg(b, c, d, a, x[i + 12], 20, -1926607734);

			a = hh(a, b, c, d, x[i + 5], 4, -378558);
			d = hh(d, a, b, c, x[i + 8], 11, -2022574463);
			c = hh(c, d, a, b, x[i + 11], 16, 1839030562);
			b = hh(b, c, d, a, x[i + 14], 23, -35309556);
			a = hh(a, b, c, d, x[i + 1], 4, -1530992060);
			d = hh(d, a, b, c, x[i + 4], 11, 1272893353);
			c = hh(c, d, a, b, x[i + 7], 16, -155497632);
			b = hh(b, c, d, a, x[i + 10], 23, -1094730640);
			a = hh(a, b, c, d, x[i + 13], 4, 681279174);
			d = hh(d, a, b, c, x[i + 0], 11, -358537222);
			c = hh(c, d, a, b, x[i + 3], 16, -722521979);
			b = hh(b, c, d, a, x[i + 6], 23, 76029189);
			a = hh(a, b, c, d, x[i + 9], 4, -640364487);
			d = hh(d, a, b, c, x[i + 12], 11, -421815835);
			c = hh(c, d, a, b, x[i + 15], 16, 530742520);
			b = hh(b, c, d, a, x[i + 2], 23, -995338651);

			a = ii(a, b, c, d, x[i + 0], 6, -198630844);
			d = ii(d, a, b, c, x[i + 7], 10, 1126891415);
			c = ii(c, d, a, b, x[i + 14], 15, -1416354905);
			b = ii(b, c, d, a, x[i + 5], 21, -57434055);
			a = ii(a, b, c, d, x[i + 12], 6, 1700485571);
			d = ii(d, a, b, c, x[i + 3], 10, -1894986606);
			c = ii(c, d, a, b, x[i + 10], 15, -1051523);
			b = ii(b, c, d, a, x[i + 1], 21, -2054922799);
			a = ii(a, b, c, d, x[i + 8], 6, 1873313359);
			d = ii(d, a, b, c, x[i + 15], 10, -30611744);
			c = ii(c, d, a, b, x[i + 6], 15, -1560198380);
			b = ii(b, c, d, a, x[i + 13], 21, 1309151649);
			a = ii(a, b, c, d, x[i + 4], 6, -145523070);
			d = ii(d, a, b, c, x[i + 11], 10, -1120210379);
			c = ii(c, d, a, b, x[i + 2], 15, 718787259);
			b = ii(b, c, d, a, x[i + 9], 21, -343485551);

			a = add(a, olda);
			b = add(b, oldb);
			c = add(c, oldc);
			d = add(d, oldd);
		}
		return rhex(a) + rhex(b) + rhex(c) + rhex(d);
	}


}

// sessionStorage lève dans une fenêtre privée sans stockage ou une iframe isolée, d'où le try de chaque accès
Ajax.Tab = class {

	static key = 'session-tab';
	static field = 'x-session-tab';

	static start() {

		if(this.get() === null) {
			this.pull('new');
		}

	}

	static stop() {

		try {
			sessionStorage.removeItem(this.key);
		} catch(e) {
		}

	}

	static pushHeader(headers) {

		const sid = this.get();

		if(sid !== null) {
			headers.set('x-session-tab', sid);
		}

	}

	/*
	 * Un formulaire posté hors ajax ouvre une navigation, qui ne peut pas porter l'en-tête : sans ce
	 * champ, il partirait sous le cookie du navigateur et écrirait sous le compte de la personne.
	 * Posé à l'envoi et jamais au rendu, pour que l'identifiant ne parte que vers la même origine
	 * (protocole, hôte et port), et jamais dans une adresse : un formulaire en GET n'en reçoit pas.
	 *
	 * `getAttribute()` et non `form.method` ou `form.action`, qu'un champ nommé `method` ou `action`
	 * remplace sur l'élément.
	 */
	static pushField(form, submitter) {

		let field = form.querySelector('input[name="'+ this.field +'"]');

		if(this.acceptField(form, submitter) === false) {
			// Un champ resté d'un envoi précédent, dans un onglet déconnecté depuis, porterait une session morte
			field?.remove();
			return;
		}

		if(field === null) {
			field = document.createElement('input');
			field.type = 'hidden';
			field.name = this.field;
			form.append(field);
		}

		field.value = this.get();

	}

	// En production, aucun onglet n'a d'identifiant : la sortie en tête laisse chaque envoi intact
	static acceptField(form, submitter) {

		if(
			this.get() === null ||
			form.hasAttribute('data-ajax-form')
		) {
			return false;
		}

		const method = (submitter?.getAttribute('formmethod') ?? form.getAttribute('method') ?? 'get').toLowerCase();

		if(method !== 'post') {
			return false;
		}

		// Une action que l'analyseur refuse ne part de toute façon pas vers la page
		try {
			return (new URL(submitter?.getAttribute('formaction') ?? form.getAttribute('action') ?? '', document.baseURI).origin === location.origin);
		} catch(e) {
			return false;
		}

	}

	static pull(sid) {

		if(sid === null) {
			return;
		}

		try {
			sessionStorage.setItem(this.key, sid);
		} catch(e) {
		}

	}

	static get() {

		try {
			return sessionStorage.getItem(this.key);
		} catch(e) {
			return null;
		}

	}

}

// En capture sur window, le premier nœud traversé : un écouteur qui couperait la propagation ne fait pas partir le formulaire sans son champ
window.addEventListener('submit', e => Ajax.Tab.pushField(e.target, e.submitter), true);

// form.submit() ne lève pas l'événement submit. Le natif est pris dans la fermeture, pour qu'un second chargement du fichier
// enveloppe l'enveloppe au lieu de s'appeler lui-même
(() => {

	const submit = HTMLFormElement.prototype.submit;

	// Le finally : le formulaire part même si la pose du champ lève
	HTMLFormElement.prototype.submit = function() {
		try {
			Ajax.Tab.pushField(this, null);
		} finally {
			submit.call(this);
		}
	};

})();


/*
 * Ajax handling
 */
document.delegateEventListener('click', '[data-ajax]', function(e) {

	e.preventDefault();

	if(isUnderEditable(this)) {
		return;
	}

	e.stopImmediatePropagation();

	const className = this.dataset.ajaxClass ?
		evalClass(this.dataset.ajaxClass) :
		Ajax.Query;

	let url = this.getAttribute('data-ajax');

	if(this.dataset.ajaxQueryString) {
		url += (url.includes('?') ? '&' : '?') + new URLSearchParams(JSON.parse(this.dataset.ajaxQueryString)).toString();
	}

	const object = new className(this);

	if(this.dataset.ajaxDownload !== undefined) {
		object.download(this.dataset.ajaxDownload);
	}

	const enable = startWaiter(this);

	switch(this.dataset.ajaxMethod) {

		case 'get' :

			object
				.url(url)
				.method('get');

			break;

		case 'post' :
		default :

			const body = new URLSearchParams(this.hasAttribute('data-ajax-body') ? JSON.parse(this.dataset.ajaxBody) : []);

			this.post(body);

			object
				.url(url)
				.method('post')
				.body(body);

			break;

	}

	// Le lien d'annulation d'une pastille la fige au clic (`Lime.Alert.showToast()`) : elle part à la
	// réponse, quelle qu'elle soit
	const toast = this.closest('.util-toast');

	const settle = () => {
		enable();
		if(toast !== null) {
			Lime.Alert.hideToast(toast, false);
		}
	};

	return object
		.fetch()
		.then(settle, settle);

});

document.delegateEventListener('click', '[data-get]', function(e) {

	// Pris en capture sur document, ce clic passe ici avant le lien qu'il touche : un lien posé dans l'élément, ou
	// autour de lui, garde son clic. Il se lit sur la cible du clic, jamais sur le survol, qui reste sur un lien
	// retiré sous le pointeur, la croix d'un panneau fermé, faute de mouseleave.
	const link = e.target.closest('a');

	if(link !== null && link !== this) {
		return;
	}

	e.preventDefault();

	if(isUnderEditable(this)) {
		return;
	}

	e.stopImmediatePropagation();

	const object = this.hasAttribute('data-ajax-class') ?
		evalClass(this.getAttribute('data-ajax-class')) :
		Ajax.Navigation;

	new object()
		.method('get')
		.url(this.getAttribute('data-get'))
		.fetch();

});

/*
 * Navigation handling
 */

document.delegateEventListener('click', '[data-href]', function(e) {

	e.preventDefault();

	if(isUnderEditable(this)) {
		return;
	}

	e.stopImmediatePropagation();

	window.location.href = this.dataset.href;

});

document.delegateEventListener('click', 'a[href]', function(e) {

	if(isUnderEditable(this)) {
		e.preventDefault();
		return;
	}

	let node = e.target;

	do {

		switch(node.dataset.ajaxNavigation) {

			case 'never' :
				return true;

			case 'touch' :
				if(isTouch() === FALSE) {
					return true;
				}
				break;

			case 'notouch' :
				if(isTouch()) {
					return true;
				}

		}

		if(node === this) {
			break;
		}

		node = node.parentElement;

	} while(node !== null);

	if(this.getAttribute('target') === '_blank') {
		return true;
	}

	if(this.getAttribute('href').startsWith('#')) {
		return true;
	}

	if(e.ctrlKey !== false || e.metaKey !== false) {
		return true;
	}

	const href = this.getAttribute('href');

	if(Ajax.Navigation.isUrlValid(href) === false) {
		return true;
	}

	e.preventDefault();

	const object = new Ajax.Navigation(this);
	const enable = startWaiter(node);

	if(this.dataset.ajaxDownload !== undefined) {
		object.download(this.dataset.ajaxDownload);
	}

	if(this.dataset.ajaxKeepScroll !== undefined) {
		object.keepScroll();
	}

	object
		.url(href)
		.fetch()
		.then(() => enable(), () => enable());

});

/**
 * Page loaded
 */
document.addEventListener('DOMContentLoaded', () => {

	// Part aussi au chargement complet, après le parseRender() de lime.js, chargé avant : un écouteur
	// qui remet l'écran à zéro efface ce qu'un onrender vient de poser.
	document.dispatchEvent(new CustomEvent('navigation.wakeup'));

	document.body.dataset.context = location.href;

	if(Ajax.Asset.loaded.length === 0) {

		qsa('script[type="text/javascript"]', node => {
			const src = node.getAttribute('src');
			if(src) {
				Ajax.Asset.loaded.push(src.indexOf('?') === -1 ? src : src.substring(0, src.indexOf('?')));
			}
		});

		qsa('link[type="text/css"]', node => {
			const href = node.getAttribute('href');
			if(href) {
				Ajax.Asset.loaded.push(href.indexOf('?') === -1 ? href : href.substring(0, href.indexOf('?')));
			}
		});

	}

});
