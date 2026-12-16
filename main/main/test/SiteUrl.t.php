<?php
namespace main;

/**
 * Les liens du gabarit vers les pages du site (pied de page, menu des fonctionnalités, compte) restent
 * relatifs sur l'hôte principal et deviennent absolus ailleurs : `<base href>` pose l'hôte courant
 * (`Root.php`), donc un lien relatif servi par `boutique.` ou `reseau.` y reste et tombe en 404.
 */
class SiteUrlTest extends \Test {

	/**
	 * Les chemins que le gabarit laisse relatifs sur tout hôte, parce que les vhosts de `boutique.` et de
	 * `reseau.` les servent eux-mêmes. Tout autre lien relatif du gabarit y tombe en 404.
	 */
	const RELATIVE_KEPT = [
		'/static/' => 'les icônes du gabarit, servies par le passage static.cfg de chaque vhost',
		'/user/' => 'la connexion et le retour sur son compte restent sur l\'hôte de la page, qui y revient ensuite, comme dans ShopTemplate : passage /user/ de chaque vhost',
	];

	public function testSiteUrlByHost(): void {

		$host = \Lime::getHost();
		$url = \Lime::getUrl();
		$domain = \Lime::getDomain();

		$this->assertEquals('/presentation/faq', \RootTemplate::getSiteUrl('/presentation/faq', $host), 'hôte principal');
		$this->assertEquals($url.'/presentation/faq', \RootTemplate::getSiteUrl('/presentation/faq', 'boutique.'.$domain), 'boutique');
		$this->assertEquals($url.'/presentation/faq', \RootTemplate::getSiteUrl('/presentation/faq', 'reseau.'.$domain), 'réseau');
		$this->assertEquals($url.'/presentation/faq', \RootTemplate::getSiteUrl('/presentation/faq', 'demo.'.$domain), 'démonstration');
		$this->assertEquals($url.'/presentation/faq', \RootTemplate::getSiteUrl('/presentation/faq', NULL), 'ligne de commande');

	}

	public function testDefaultHostIsTheRequestedOne(): void {

		// En ligne de commande, LIME_HOST vaut NULL (framework/core/Route.php) : le défaut rend donc l'adresse absolue.
		$this->assertEquals(\Lime::getUrl().'/presentation/offres', \RootTemplate::getSiteUrl('/presentation/offres'));

	}

	/**
	 * Le gabarit rendu comme sur un autre hôte que le site : en ligne de commande, `LIME_HOST` vaut NULL et
	 * `getSiteUrl()` rend donc l'adresse absolue. Le menu du compte liste des groupes, dont les liens partaient
	 * relatifs sur `reseau.` : `/groupe/{id}` y rendait la 404. Connecté puis anonyme, pour les deux gabarits
	 * servis hors du site (`BaseTemplate` sur `reseau.`, le bandeau de `ShopTemplate` sur `boutique.`).
	 */
	public function testTemplateLinksOnAnotherHost(): void {

		$relative = [];
		$kept = [];

		// Le pied de page de `ShopTemplate` est celui de la boutique, qui lit la boutique : seul son bandeau est commun.
		foreach([\BaseTemplate::class => ['getNav', 'getFooter'], \shop\ShopTemplate::class => ['getNav']] as $class => $methods) {

			foreach([TRUE, FALSE] as $isLogged) {

				$t = new $class();
				$t->setData($this->getTemplateData($isLogged));

				$h = '';

				foreach($methods as $method) {
					$h .= new \ReflectionMethod($t, $method)->invoke($t);
				}

				preg_match_all('/\b(?:href|action|data-ajax)="(\/[^"]*)"/', $h, $matches);

				foreach($matches[1] as $path) {

					$prefix = array_find(array_keys(self::RELATIVE_KEPT), fn(string $prefix) => str_starts_with($path, $prefix));

					if($prefix === NULL) {
						$relative[] = $class.($isLogged ? ' connecté' : ' anonyme').' '.$path;
					} else {
						$kept[] = $prefix;
					}

				}

			}

		}

		$this->assertEquals([], $relative, 'lien relatif du gabarit hors du site : '.implode(', ', $relative));

		$unused = array_values(array_diff(array_keys(self::RELATIVE_KEPT), $kept));
		$this->assertEquals([], $unused, 'RELATIVE_KEPT : chemin déclaré qu\'aucun lien ne porte plus : '.implode(', ', $unused));

	}

	/** Un compte à deux groupes, qui fait lister ses structures au menu. Des éléments fictifs, sans lecture. */
	private function getTemplateData(bool $isLogged): \stdClass {

		$data = new \stdClass();
		$data->isLogged = $isLogged;
		$data->userDeletedAt = $isLogged ? '2026-10-01' : NULL;
		$data->browserObsolete = FALSE;

		if($isLogged) {

			$data->eUserOnline = new \user\User(['id' => 4000000001, 'firstName' => 'zzTest', 'lastName' => 'gabarit', 'email' => 'zztest.gabarit@example.org', 'vignette' => NULL, 'eUserAvatar' => new \user\UserAvatar()]);
			$data->logInExternal = [new \user\User(['email' => 'zztest.gabarit@example.org'])];

			$ccStructure = new \Collection();
			$ccStructure->setDepth(2);
			$ccStructure[\structure\Structure::COMMUNITY] = new \Collection([
				4000000001 => new \structure\Structure(['id' => 4000000001, 'name' => 'zzTest groupe', 'type' => \structure\Structure::COMMUNITY, 'communityType' => \structure\Structure::NETWORK, 'vignette' => NULL, 'logo' => NULL, 'defaultLogo' => \structure\Structure::NETWORK]),
				4000000002 => new \structure\Structure(['id' => 4000000002, 'name' => 'zzTest groupe voisin', 'type' => \structure\Structure::COMMUNITY, 'communityType' => \structure\Structure::NETWORK, 'vignette' => NULL, 'logo' => NULL, 'defaultLogo' => \structure\Structure::NETWORK]),
			]);

			$data->ccStructureUser = $ccStructure;
			$data->nStructureUser = 2;
			$data->hasLearning = TRUE;
			$data->hasCommunityHome = FALSE;

		} else {

			$data->eUserOnline = new \user\User();
			$data->logInExternal = NULL;
			$data->ccStructureUser = new \Collection();
			$data->nStructureUser = 0;
			$data->hasLearning = FALSE;
			$data->hasCommunityHome = FALSE;

		}

		return $data;

	}

}
?>
