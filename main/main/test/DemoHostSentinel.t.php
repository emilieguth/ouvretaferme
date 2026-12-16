<?php
namespace main;

/**
 * Chaque hôte que le code compose devant le domaine du site dit ce qu'il devient sur la démo.
 *
 * La démo ne sert que `www`, l'apex et `media` : `boutique.`, `site.`, `reseau.` et `api.` n'y existent pas. Un lien
 * vers l'un d'eux y mènerait à un hôte sans réponse, ou, s'il était un jour servi, hors de ce que la démo borne.
 * Les trois fabriques d'adresses (`ShopUi::domain()`, `WebsiteUi::url()`, `CommunityUi::domain()`) mènent donc, sous
 * `ENV_DEMO`, à la page `/hors-demo`. Rien ne le rappelle à celui qui composera demain un cinquième hôte : il
 * travaillera dans un autre package, en dev, où tous les hôtes répondent.
 *
 * L'inventaire est celui des chaines qui finissent par un préfixe d'hôte (`'boutique.'`, `'://api.'`) collées à
 * `Lime::getDomain()`, dans les sources hors tests. Il ne voit pas un hôte écrit en entier dans une constante ni un
 * domaine lu ailleurs que par `Lime::getDomain()`.
 *
 * Lancement : dev/test package=main file=DemoHostSentinel
 */
class DemoHostSentinelTest extends \dev\SentinelTest {

	/** Chaque préfixe d'hôte, par fichier, et ce qu'il devient sur la démo. */
	const HOSTS = [
		'base/structure/Structure.s.php:reseau' => 'non servi sur la démo : ses liens passent par CommunityUi::domain(), qui mène à /hors-demo sous ENV_DEMO',
		'main/website/Website.s.php:site' => 'non servi sur la démo : ses liens passent par WebsiteUi::url(), qui mène à /hors-demo sous ENV_DEMO',
		'commercialisation/shop/Shop.s.php:boutique' => 'non servi sur la démo : ses liens passent par ShopUi::domain(), qui mène à /hors-demo sous ENV_DEMO',
		'community/forum/Forum.s.php:communaute' => 'l\'ancien hôte de la communauté, que la production ne sert plus : ForumSetting::formerDomain() ne fait que reconnaître un lien vers un membre collé depuis lui, et les liens de la communauté passent par ForumUi::url(), qui mène à /hors-demo sous ENV_DEMO',
		'base/media/Media.s.php:media' => 'servi par la démo, c\'est l\'hôte de ses images',
		'framework/api/page/demo.p.php:api' => 'non servi sur la démo : la page d\'essai de l\'API appelle un hôte qui n\'y répond pas, et les clés d\'API y sont refusées (base/structure/page/apiKey.p.php)',
		'accounting/financialYear/api/FinancialYear_0_1beta.a.php:api' => 'non servi sur la démo : l\'adresse n\'est rendue que dans une réponse de l\'API, qui n\'y répond pas',
		'main/website/ui/Manage.u.php:www' => 'servi par la démo, et la chaine est une consigne DNS affichée, pas un lien',
	];

	public function init(): void {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(str_ends_with($file, '.t.php')) {
				continue;
			}

			$code = file_get_contents($path);

			if(str_contains($code, 'getDomain') === FALSE) {
				continue;
			}

			foreach(self::getHosts($code) as $host => $line) {
				$this->addFoundKey('host', $file, $host, $line);
			}

		}

	}

	public function testEveryHostSaysWhatItBecomesOnDemo(): void {

		$this->assertDeclared('host', self::HOSTS, 'hôte composé devant Lime::getDomain() sans dire ce qu\'il devient sur la démo, qui ne sert que www et media : faire passer ses liens par une fabrique qui mène à /hors-demo sous ENV_DEMO, comme ShopUi::domain(), puis le déclarer avec ce qu\'il devient');

	}

	public function testDetectorFindsHostPrefix(): void {

		$found = self::getHosts('<?php $a = \'zzhote.\'.\Lime::getDomain(); $b = Lime::getProtocol().\'://zzapi.\'.Lime::getDomain().\'/x\'; $c = \'.\'.\Lime::getDomain(); $d = $id.\'@\'.\Lime::getDomain(); $e = encode(\Lime::getDomain().$url);');

		$this->assertEquals(['zzhote', 'zzapi'], array_keys($found), 'le détecteur relève un préfixe d\'hôte collé au domaine, pas le point seul d\'un cookie, une adresse e-mail ni le domaine nu');

	}

	/**
	 * Les préfixes d'hôte collés à `Lime::getDomain()` dans un code, et leur ligne.
	 * @return array<string, int>
	 */
	private static function getHosts(string $code): array {

		$tokens = \dev\SentinelLib::getTokens($code);

		$hosts = [];

		foreach($tokens as $position => [$type, $text, $line]) {

			if($type !== T_CONSTANT_ENCAPSED_STRING or preg_match('/([a-z0-9-]+)\.[\'"]$/', $text, $match) !== 1) {
				continue;
			}

			$next = array_slice($tokens, $position + 1, 4);

			if(
				count($next) === 4 and
				$next[0][1] === '.' and
				in_array($next[1][1], ['Lime', '\Lime'], TRUE) and
				$next[2][0] === T_DOUBLE_COLON and
				$next[3][1] === 'getDomain'
			) {
				$hosts[$match[1]] = $line;
			}

		}

		return $hosts;

	}

}
?>
