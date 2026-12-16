<?php
namespace util;

/**
 * Une requête bornée par `Ajax.Query.timeout()` que le serveur laisse sans réponse est abandonnée au délai : elle
 * échoue comme une coupure, `expired` posé, et le lien est rendu. Avant, « Vente payée » de la caisse gardait son
 * attente sans rien dire, 51 s mesurées au glaçon du 20/11/2026. Un autre échec du réseau n'est pas expiré, et une
 * réponse venue dans le délai se rend comme avant. `expired` est posé avant unlock(), que la caisse retient au délai
 * (`SellingMarketDeviceSend.getBounded()`).
 */
class AjaxTimeoutTest extends \Test {

	public function testExpiredFailsAndReleasesTheLink() {

		$this->assertEquals(
			['ko' => 1, 'ok' => 0, 'rejected' => 1, 'resolved' => 0, 'locked' => FALSE, 'disabled' => 0, 'signalled' => TRUE, 'unlocked' => [TRUE]],
			$this->runQuery('hang'),
			'au délai, la requête échoue, expirée, et le lien est rendu'
		);

	}

	/** Un navigateur sans AbortSignal.timeout(), Safari avant la version 16, abandonne au même délai. */
	public function testExpiredWithoutAbortSignalTimeout() {

		$this->assertEquals(
			['ko' => 1, 'ok' => 0, 'rejected' => 1, 'resolved' => 0, 'locked' => FALSE, 'disabled' => 0, 'signalled' => TRUE, 'unlocked' => [TRUE]],
			$this->runQuery('hang', FALSE),
			'sans AbortSignal.timeout(), le minuteur abandonne la requête au délai'
		);

	}

	/**
	 * Un navigateur qui rejette l'abandon sans en rendre la raison, comme une AbortError, le dit encore au délai. Le
	 * délai est posé ici par `data-ajax-timeout` sur le lien, comme le fait « Vente payée » de l'ancienne caisse.
	 */
	public function testExpiredWithoutTheReasonOfTheSignal() {

		$this->assertEquals(
			['ko' => 1, 'ok' => 0, 'rejected' => 1, 'resolved' => 0, 'locked' => FALSE, 'disabled' => 0, 'signalled' => TRUE, 'unlocked' => [TRUE]],
			$this->runQuery('hangWithoutReason', FALSE, TRUE),
			'une AbortError au délai se lit comme l\'expiration'
		);

	}

	public function testOtherFailureIsNotExpired() {

		$this->assertEquals(
			['ko' => 1, 'ok' => 0, 'rejected' => 1, 'resolved' => 0, 'locked' => FALSE, 'disabled' => 0, 'signalled' => TRUE, 'unlocked' => [FALSE]],
			$this->runQuery('refused'),
			'une coupure qui n\'est pas le délai n\'est pas expirée'
		);

	}

	public function testAnswerBeforeTheDelayIsRendered() {

		$this->assertEquals(
			['ko' => 0, 'ok' => 1, 'rejected' => 0, 'resolved' => 1, 'locked' => FALSE, 'disabled' => 0, 'signalled' => TRUE, 'unlocked' => [FALSE]],
			$this->runQuery('answer'),
			'la réponse venue dans le délai se rend, sans expirer après le délai'
		);

	}

	/**
	 * Charge `ajax.js` sous node, borne à 20 ms la requête d'un lien, par timeout() ou, avec `$byAttribute`, par
	 * `data-ajax-timeout` sur le lien, et la fait poster vers un `fetch()` qui, selon `$server`, ne répond jamais et
	 * ne rejette qu'à l'abandon par le signal, sous sa raison (`hang`) ou sous une AbortError (`hangWithoutReason`),
	 * rejette aussitôt comme une coupure (`refused`) ou répond tout de suite (`answer`). Rend, 100 ms plus tard, les
	 * échecs et réussites, l'issue de la promesse, le verrou du lien, ses boutons encore désactivés, si `fetch()` a
	 * reçu un signal et ce que valait `expired` à chaque unlock(). Sans `$abortSignalTimeout`, le navigateur simulé
	 * n'a pas AbortSignal.timeout(). Le script part par l'entrée standard, la commande ne se compose que de littéraux
	 * (`ShellCommandSentinel`).
	 */
	private function runQuery(string $server, bool $abortSignalTimeout = TRUE, bool $byAttribute = FALSE): array {

		$script = '
			const vm = require("vm");
			const source = require("fs").readFileSync('.json_encode(__DIR__.'/../static/js/ajax.js').', "utf8");

			const server = '.json_encode($server).';
			const counts = {ko: 0, ok: 0, rejected: 0, resolved: 0, locked: null, disabled: 0, signalled: false, unlocked: []};

			let signal = null;

			const fakeFetch = (url, settings) => {

				signal = settings.signal ?? null;

				switch(server) {

					case "hang" :
					case "hangWithoutReason" :
						return new Promise((resolve, reject) => {
							if(signal !== null) {
								signal.addEventListener("abort", () => reject(server === "hang" ? signal.reason : new DOMException("", "AbortError")));
							}
						});

					case "refused" :
						return Promise.reject(new TypeError("Failed to fetch"));

					case "answer" :
						return Promise.resolve({ok: true, status: 200, headers: {get: () => null}, text: () => Promise.resolve("{}")});

				}

			};

			const byAttribute = '.json_encode($byAttribute).';
			const attributes = byAttribute ? {"data-ajax-timeout": "20"} : {};
			const submits = new Set();

			const link = {
				isConnected: true,
				getAttribute: name => attributes[name] ?? null,
				hasAttribute: name => name in attributes,
				setAttribute: (name, value) => { attributes[name] = value; },
				dispatchEvent: () => {},
				qsa: (selector, callback) => callback({
					setAttribute: () => submits.add("submit"),
					removeAttribute: () => submits.delete("submit")
				})
			};

			const context = vm.createContext({
				window: {addEventListener: () => {}},
				document: {delegateEventListener: () => {}, addEventListener: () => {}, dispatchEvent: () => {}},
				CustomEvent: class {},
				HTMLFormElement: class {},
				Headers: Headers,
				AbortSignal: '.($abortSignalTimeout ? 'AbortSignal' : 'class {}').',
				AbortController: AbortController,
				DOMException: DOMException,
				URLSearchParams: URLSearchParams,
				FormData: FormData,
				setTimeout: setTimeout,
				clearTimeout: clearTimeout,
				fetch: fakeFetch,
				Lime: {
					Alert: {
						hideErrors: () => {}
					}
				}
			});

			vm.runInContext(source + ";globalThis.Ajax = Ajax;", context);

			const query = new context.Ajax.Query(link);

			if(byAttribute === false) {
				query.timeout(20);
			}

			const ko = query.ko;
			query.ko = function(...args) { counts.ko++; return ko.apply(this, args); };

			const ok = query.ok;
			query.ok = function(...args) { counts.ok++; return ok.apply(this, args); };

			const unlock = query.unlock;
			query.unlock = function(...args) { counts.unlocked.push(this.expired); return unlock.apply(this, args); };

			query.renderOk = () => Promise.resolve(false);

			query
				.url("/selling/market:doPaidMarketSale")
				.body({id: 1})
				.fetch()
				.then(() => { counts.resolved++; }, () => { counts.rejected++; });

			setTimeout(() => {
				counts.locked = (context.Ajax.Query.elementsLocked[query.getLockId()] !== undefined);
				counts.disabled = submits.size;
				counts.signalled = (signal !== null);
				process.stdout.write(JSON.stringify(counts));
				process.exit(0);
			}, 100);
		';

		return $this->evalNode($script) ?? [];

	}

}
?>
