<?php
namespace selling;

/**
 * Ce que les tests de la caisse joués sous node partagent sans décor en base.
 */
abstract class MarketDeviceNodeFixtureTest extends \Test {

	/**
	 * Le délai d'Ajax.Query.timeout() tel que le cadriciel le tient (`framework/util/static/js/ajax.js`), posé sous les
	 * requêtes simulées des scènes, qui n'ont que ce qu'elles regardent. Au délai, le navigateur abandonne la requête :
	 * elle ne répond plus, donc ne rend plus son verrou et ne se rend plus ; `expired` se pose, puis unlock() et ko()
	 * viennent sans statut. Le délai part après le verrou du nœud, qui lève avant toute promesse. Se joue une fois
	 * `marketDeviceSend.js` chargé, avant la scène.
	 */
	const AJAX_TIMEOUT = '
		{
			const Send = context.SellingMarketDeviceSend;
			const getBounded = Send.getBounded.bind(Send);
			const timed = new Map();

			Send.getBounded = parent => {

				if(timed.has(parent) === false) {

					timed.set(parent, class extends parent {

						fetchTimeout = null;
						expired = false;
						aborted = false;

						timeout(ms) {
							this.fetchTimeout = ms;
							return this;
						}

						fetch() {

							const response = super.fetch();

							if(this.fetchTimeout === null) {
								return response;
							}

							return new Promise((resolve, reject) => {

								const timer = setTimeout(() => {
									this.expired = true;
									this.unlock();
									this.aborted = true;
									super.ko("", reject);
								}, this.fetchTimeout);

								response.then(resolve, reject).finally(() => clearTimeout(timer));

							});

						}

						unlock() {
							return this.aborted ? false : super.unlock();
						}

						ok(text, resolve, reject) {
							if(this.aborted === false) {
								super.ok(text, resolve, reject);
							}
						}

						ko(text, reject) {
							if(this.aborted === false) {
								super.ko(text, reject);
							}
						}

					});

				}

				return getBounded(timed.get(parent));

			};
		}
	';

}
?>
