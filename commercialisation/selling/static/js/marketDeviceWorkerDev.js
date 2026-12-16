/**
 * L'interrupteur de coupure de la caisse, en dev seulement (chantier caisse, lot L3d) : `MarketDeviceLib::getWorker()`
 * ne l'ajoute au service worker que dans cet environnement. Tant que le cache `selling-coupure-dev` contient
 * `/coupure`, les pages de la caisse vivent comme sans réseau : la navigation reçoit la coquille, les fichiers de la
 * coquille viennent de son cache, et toute autre requête échoue comme une coupure.
 *
 * La session le pose depuis la caisse par `caches.open('selling-coupure-dev').then(cache => cache.put('/coupure',
 * new Response('1')))`, et le lève par `cache.delete('/coupure')`. Son état vit hors des caches de la caisse, qui
 * ne gardent rien de la dev.
 */
class SellingMarketDeviceWorkerDev {

	/** Un test de présence, qui ne crée pas le cache qu'il cherche, comme le ferait `caches.open()`. */
	static isCut() {

		return caches.has('selling-coupure-dev')
			.then(found => found ? caches.open('selling-coupure-dev').then(cache => cache.match('/coupure')) : undefined)
			.then(response => response !== undefined);

	}

	static start() {

		SellingMarketDeviceWorker.reach = request => this.isCut()
			.then(cut => cut ? Promise.reject(new TypeError('Coupure de la dev')) : fetch(request));

		// Écouté avant celui de la caisse, il ne répond qu'aux requêtes que celle-ci laisse au réseau
		self.addEventListener('fetch', event => {

			if(SellingMarketDeviceWorker.decide(event.request, self.location.origin) === null) {
				event.respondWith(this.isCut().then(cut => cut ? Response.error() : fetch(event.request)));
			}

		});

	}

}
