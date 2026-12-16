/**
 * Le service worker de la caisse quand plus aucune structure n'a la caisse sur appareil (chantier caisse, lot L3d) :
 * le navigateur le revérifie à chaque navigation sous `/caisse/`, et celui-ci retire l'inscription et la coquille.
 * La base de l'appareil reste entière : une vente qui attend part à la prochaine connexion de son vendeur.
 */
self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', event => event.waitUntil(
	caches.keys()
		.then(names => Promise.all(names
			.filter(name => name.startsWith('selling-caisse-'))
			.map(name => caches.delete(name))))
		.then(() => self.registration.unregister())
));
