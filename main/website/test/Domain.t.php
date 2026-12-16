<?php
namespace website;

/**
 * Les certificats des domaines personnalisés ne coupent plus nginx.
 *
 * Jusqu'au 26/09/2026, `DomainLib::buildCertificate()` lançait certbot en mode standalone, qui arrête
 * nginx pour occuper le port 80, et reprenait chaque nuit, sans limite, les sites dont le certificat
 * avait échoué : trois domaines abandonnés coupaient tous les sites trois fois par nuit (journal du
 * serveur, 25 et 26/09, 02:37). Ce qui s'y prouve :
 * 1. un échec de certificat compte ses essais et n'est plus repris au-delà de `DOMAIN_MAX_TRY` ;
 * 2. le fichier nginx d'un domaine sert le défi de Let's Encrypt sur le port 80, sécurisé ou non,
 *    sans quoi le mode webroot échouerait là où le standalone réussissait ;
 * 3. la page de test d'un domaine ne se lit que sur une IP publique (constat de sécurité du 16/11/2026).
 *
 * Le premier cas pose un site à domaine personnalisé sur une structure du décor, dans une transaction annulée.
 *
 * Lancement : dev/test package=website file=Domain
 */
class DomainTest extends \Test {

	const ACME = 'include /var/www/otf/main/main/conf/rewrite/acme.cfg;';

	public function testCertificateTriesAreBounded(): void {

		$eStructure = new \structure\Structure(['id' => \structure\FixtureLib::F1]);

		if($this->assertDecorPresent(\reference\WebsiteDomainLib::getByStructure($eStructure)->empty(), 'la structure '.\structure\FixtureLib::F1.' du décor sans site') === FALSE) {
			return;
		}

		\reference\WebsiteDomain::model()->beginTransaction();

		try {

			// Sans `build()` : le site et son domaine se posent tels qu'un site configuré les laisse, pour la seule
			// lecture de la reprise des certificats, et partent avec la transaction.
			$eWebsiteDomain = new \reference\WebsiteDomain([
				'structure' => $eStructure,
				'internalDomain' => 'zztest-domain-'.uniqid(),
				'domain' => 'www.zztest-domain-'.uniqid().'.fr',
			]);

			\reference\WebsiteDomainLib::create($eWebsiteDomain);

			// Sans `build()` ni Lib : ces deux colonnes n'ont aucun formulaire, et l'état posé s'annule avec la transaction.
			\reference\WebsiteDomain::model()->update($eWebsiteDomain, [
				'domainStatus' => \reference\WebsiteDomain::FAILURE_CERTIFICATE_CREATED,
				'domainTry' => WebsiteSetting::DOMAIN_MAX_TRY - 1
			]);

			$this->assertTrue(in_array($eWebsiteDomain['id'], DomainLib::getForCertificate()->getIds()), 'un échec sous la limite est repris');

			\reference\WebsiteDomain::model()->update($eWebsiteDomain, [
				'domainTry' => WebsiteSetting::DOMAIN_MAX_TRY
			]);

			$this->assertFalse(in_array($eWebsiteDomain['id'], DomainLib::getForCertificate()->getIds()), 'un échec à la limite ne relance plus certbot');

		} finally {
			\reference\WebsiteDomain::model()->rollBack();
		}

	}

	/**
	 * Le domaine d'un site est saisi par l'utilisateur : une adresse qui mène à la machine ou à un réseau
	 * privé n'est pas jointe, écrite en nom, en IP ou en entier.
	 */
	public function testPingRefusesPrivateAddress(): void {

		foreach(['http://127.0.0.1/:test', 'https://localhost/:test', 'http://2130706433/:test', 'http://10.1.2.3/:test', 'http://169.254.169.254/:test', 'http://[::1]/:test'] as $url) {
			$this->assertEquals('', DomainLib::getPing($url), $url);
		}

	}

	public function testRewriteServesChallengeUnsecured(): void {

		$content = DomainLib::getRewriteContent('www.zztest.fr', FALSE);

		$this->assertEquals(1, substr_count($content, self::ACME), 'le seul bloc, en port 80, sert le défi');

	}

	public function testRewriteServesChallengeSecured(): void {

		$content = DomainLib::getRewriteContent('www.zztest.fr', TRUE);

		$this->assertEquals(2, substr_count($content, self::ACME), 'le bloc 443 et le bloc 80 servent le défi');
		$this->assertTrue(str_contains($content, "location / {\n\t\treturn 301 https://www.zztest.fr"), 'la redirection du port 80 vit dans une location, sinon elle passe devant le défi');

	}

}
?>
