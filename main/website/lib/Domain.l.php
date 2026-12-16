<?php
namespace website;

class DomainLib {

	public static function buildRewrites(): void {

		if(\main\MainSetting::isCutOff()) {
			throw new \Exception('The instance is cut off, the domain of a website is neither configured nor reached');
		}

		$cWebsiteDomain = \reference\WebsiteDomain::model()
			->select('id', 'domain', 'domainStatus')
			->whereDomainStatus('IN', [\reference\WebsiteDomain::PENDING, \reference\WebsiteDomain::CERTIFICATE_CREATED])
			->getCollection();

		foreach($cWebsiteDomain as $eWebsiteDomain) {

			$domain = self::getDomain($eWebsiteDomain);

			$file = self::getRewriteFile($eWebsiteDomain);

			if(is_file($file)) {
				unlink($file);
			}

			$content = self::getRewriteContent($domain, match($eWebsiteDomain['domainStatus']) {
				\reference\WebsiteDomain::PENDING => FALSE,
				\reference\WebsiteDomain::CERTIFICATE_CREATED => TRUE
			});

			file_put_contents($file, $content);

			if(is_file($file)) {

				self::updateDomain($eWebsiteDomain, [
					'domainStatus' => match($eWebsiteDomain['domainStatus']) {
						\reference\WebsiteDomain::PENDING => \reference\WebsiteDomain::CONFIGURED_UNSECURED,
						\reference\WebsiteDomain::CERTIFICATE_CREATED => \reference\WebsiteDomain::CONFIGURED_SECURED
					}
				]);

			}

		}

		if($cWebsiteDomain->notEmpty()) {
			exec('sudo /usr/sbin/service nginx reload');  // /etc/sudoers
		}

	}

	public static function getRewritesOutdated(): \Collection {

		$cWebsiteDomain = \reference\WebsiteDomain::model()
			->select('id', 'domain', 'domainStatus')
			->whereDomainStatus('NOT IN', [\reference\WebsiteDomain::PENDING, \reference\WebsiteDomain::CERTIFICATE_CREATED])
			->getCollection();

		return $cWebsiteDomain->find(function(\reference\WebsiteDomain $eWebsiteDomain) {

			$file = self::getRewriteFile($eWebsiteDomain);

			return (
				is_file($file) and
				file_get_contents($file) !== self::getRewriteContentByStatus($eWebsiteDomain)
			);

		});

	}

	public static function refreshRewrites(\Collection $cWebsiteDomain): void {

		if(\main\MainSetting::isCutOff()) {
			throw new \Exception('The instance is cut off, the domain of a website is neither configured nor reached');
		}

		foreach($cWebsiteDomain as $eWebsiteDomain) {
			file_put_contents(self::getRewriteFile($eWebsiteDomain), self::getRewriteContentByStatus($eWebsiteDomain));
		}

		if($cWebsiteDomain->notEmpty()) {
			exec('sudo /usr/sbin/service nginx reload');  // /etc/sudoers
		}

	}

	protected static function getRewriteContentByStatus(\reference\WebsiteDomain $eWebsiteDomain): string {

		return self::getRewriteContent(self::getDomain($eWebsiteDomain), match($eWebsiteDomain['domainStatus']) {
			\reference\WebsiteDomain::CONFIGURED_UNSECURED, \reference\WebsiteDomain::PINGED_UNSECURED, \reference\WebsiteDomain::FAILURE_UNSECURED, \reference\WebsiteDomain::FAILURE_CERTIFICATE_CREATED => FALSE,
			\reference\WebsiteDomain::CONFIGURED_SECURED, \reference\WebsiteDomain::PINGED_SECURED, \reference\WebsiteDomain::FAILURE_SECURED => TRUE
		});

	}

	/*
	 * Supprimer les fichiers de rewrite obsolètes
	 */
	public static function cleanRewrites(): void {

		$files = glob(self::getRewriteDirectory().'/*');

		foreach($files as $file) {

			$id = (int)pathinfo($file, PATHINFO_FILENAME);

			if(\reference\WebsiteDomain::model()
				->whereId($id)
				->whereDomain('!=', NULL)
				->exists() === FALSE) {
				unlink($file);
			}

		}

	}

	protected static function getRewriteDirectory(): string {
		return '/var/www/otf-rewrite';
	}

	protected static function getRewriteFile(\reference\WebsiteDomain $eWebsiteDomain): string {
		return self::getRewriteDirectory().'/'.$eWebsiteDomain['id'].'.cfg';
	}

	public static function getChallengeDirectory(): string {
		return '/var/www/letsencrypt';
	}

	public static function getRewriteContent(string $url, bool $ssl): string {

		$listen = ($ssl ? 'listen 443 ssl;
	http2 on' : 'listen 80');

		$certificate = $ssl ? 'ssl_certificate /etc/letsencrypt/live/'.$url.'/fullchain.pem;
	ssl_certificate_key /etc/letsencrypt/live/'.$url.'/privkey.pem;
	include /etc/letsencrypt/options-ssl-nginx.conf;
	ssl_dhparam /etc/letsencrypt/ssl-dhparams.pem;' : '';

		$rewrite =

'server {

	'.$listen.';
	server_name '.$url.';
	root /var/www/otf;

	'.$certificate.'

	include /var/www/otf/main/main/conf/rewrite/acme.cfg;
	include /var/www/otf/framework/dev/conf/rewrite/bot.cfg;
	include /var/www/otf/framework/dev/conf/rewrite/scan.cfg;
	include /var/www/otf/main/main/conf/rewrite/minify.cfg;
	include /var/www/otf/framework/dev/conf/rewrite/static.cfg;

	location @minify {
		rewrite ^(.*)$ /_lime?$args&limeName=$1? last;
	}

	location / {
		rewrite ^(\/[a-zA-Z0-9\:\_\-\.]*)$ /_lime?$args&origin=external&limeName=/public/'.$url.'$1? last;
		rewrite ^(.*)$ /_lime?$args&origin=external&limeName=/public/'.$url.'/400? last;
	}
	
	include /var/www/otf/framework/dev/conf/rewrite/lime.cfg;
	
}

';

		if($ssl) {

			$rewrite .=

'server {

	listen 80;
	server_name '.$url.';

	include /var/www/otf/main/main/conf/rewrite/acme.cfg;

	location / {
		return 301 https://'.$url.'$request_uri;
	}

}

';

		}

		return $rewrite;

	}

	public static function buildPingUnsecure(): void {

		if(\main\MainSetting::isCutOff()) {
			throw new \Exception('The instance is cut off, the domain of a website is neither configured nor reached');
		}

		$cWebsiteDomain = \reference\WebsiteDomain::model()
			->select('id', 'domain', 'domainTry')
			->whereDomainStatus('IN', [\reference\WebsiteDomain::CONFIGURED_UNSECURED, \reference\WebsiteDomain::FAILURE_UNSECURED])
			->whereDomainTry('<', WebsiteSetting::DOMAIN_MAX_TRY)
			->getCollection();

		if($cWebsiteDomain->notEmpty()) {
			exec('sudo /usr/bin/resolvectl flush-caches');  // /etc/sudoers
		}

		foreach($cWebsiteDomain as $eWebsiteDomain) {

			$domain = self::getDomain($eWebsiteDomain);

			$ping = self::getPing('http://'.$domain.'/:test');

			if(str_contains($ping, '***OK***')) {

				self::updateDomain($eWebsiteDomain, [
					'domainTry' => 0,
					'domainStatus' => \reference\WebsiteDomain::PINGED_UNSECURED
				]);

			} else {

				self::updateDomain($eWebsiteDomain, [
					'domainTry' => $eWebsiteDomain['domainTry'] + 1,
					'domainStatus' => \reference\WebsiteDomain::FAILURE_UNSECURED
				]);

			}

		}

	}

	/**
	 * Le corps rendu par la page de test d'un domaine, vide quand elle ne se joint pas.
	 *
	 * Le domaine est saisi par l'utilisateur, donc il ne se joint que par la lecture épinglée de
	 * \util\CrawlLib : une adresse qui ne se résout pas vers une IP publique est refusée, et aucune
	 * redirection n'est suivie, sa cible échappant au contrôle de l'IP.
	 */
	public static function getPing(string $url): string {

		$resolved = \util\CrawlLib::resolve($url);

		if($resolved['ip'] === NULL) {
			return '';
		}

		$request = \util\CrawlLib::getRequest(WebsiteSetting::DOMAIN_USER_AGENT);

		return $request($url, $resolved['ip'])['body'];

	}

	public static function buildCertificate(): void {

		if(\main\MainSetting::isCutOff()) {
			throw new \Exception('The instance is cut off, the domain of a website is neither configured nor reached');
		}

		$cWebsiteDomain = self::getForCertificate();

		foreach($cWebsiteDomain as $eWebsiteDomain) {

			$domain = self::getDomain($eWebsiteDomain);

			// Jamais --standalone, qui arrête nginx pour occuper le port 80 et coupe donc tous les sites le temps de l'essai
			exec('sudo /usr/bin/certbot certonly --webroot -w '.escapeshellarg(self::getChallengeDirectory()).' -d '.escapeshellarg($domain).' -n');

			if(is_file('/etc/letsencrypt/renewal/'.$domain.'.conf')) {

				self::updateDomain($eWebsiteDomain, [
					'domainStatus' => \reference\WebsiteDomain::CERTIFICATE_CREATED
				]);

			} else {

				self::updateDomain($eWebsiteDomain, [
					'domainTry' => $eWebsiteDomain['domainTry'] + 1,
					'domainStatus' => \reference\WebsiteDomain::FAILURE_CERTIFICATE_CREATED
				]);

			}

		}

		if($cWebsiteDomain->notEmpty()) {
			exec('sudo /usr/sbin/service nginx reload');  // /etc/sudoers
		}

	}

	public static function getForCertificate(): \Collection {

		return \reference\WebsiteDomain::model()
			->select('id', 'domain', 'domainTry')
			->whereDomainStatus('IN',  [\reference\WebsiteDomain::PINGED_UNSECURED, \reference\WebsiteDomain::FAILURE_CERTIFICATE_CREATED])
			->whereDomainTry('<', WebsiteSetting::DOMAIN_MAX_TRY)
			->getCollection();

	}

	public static function buildPingSecure(): void {

		if(\main\MainSetting::isCutOff()) {
			throw new \Exception('The instance is cut off, the domain of a website is neither configured nor reached');
		}

		// Les domaines à joindre se lisent sur tout le parc, puis chacun s'écrit sous sa structure
		$cWebsiteDomain = \reference\WebsiteDomain::model()
			->select('id', 'structure', 'domain', 'domainTry')
			->whereDomainStatus('IN', [\reference\WebsiteDomain::CONFIGURED_SECURED, \reference\WebsiteDomain::FAILURE_SECURED])
			->whereDomainTry('<', WebsiteSetting::DOMAIN_MAX_TRY)
			->getCollection();

		foreach($cWebsiteDomain as $eWebsiteDomain) {

			\structure\StructureLib::runInStructure($eWebsiteDomain['structure'], migrate: FALSE, closure: function() use($eWebsiteDomain) {

				$domain = self::getDomain($eWebsiteDomain);

				$ping = self::getPing('https://'.$domain.'/:test');

				if(str_contains($ping, '***OK***')) {

					self::updateDomain($eWebsiteDomain, [
						'domainTry' => 0,
						'domainStatus' => \reference\WebsiteDomain::PINGED_SECURED
					]);

				} else {

					self::updateDomain($eWebsiteDomain, [
						'domainTry' => $eWebsiteDomain['domainTry'] + 1,
						'domainStatus' => \reference\WebsiteDomain::FAILURE_SECURED
					]);

				}

			});

		}

	}

	private static function updateDomain(\reference\WebsiteDomain $eWebsiteDomain, array $values): void {

		foreach($values as $property => $value) {
			$eWebsiteDomain[$property] = $value;
		}

		\reference\WebsiteDomainLib::update($eWebsiteDomain, array_keys($values));

	}

	private static function getDomain(\reference\WebsiteDomain $eWebsiteDomain): string {
		return match(LIME_ENV) {
			ENV_DEV => 'dev-'.$eWebsiteDomain['domain'],
			ENV_PROD, ENV_DEMO, ENV_SANDBOX, ENV_YESTERDAY => $eWebsiteDomain['domain']
		};
	}

}
?>
