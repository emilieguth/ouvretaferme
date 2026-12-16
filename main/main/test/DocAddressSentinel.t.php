<?php
namespace main;

/**
 * Les adresses de l'ancienne documentation (`/doc/…`) ne sont plus que des redirections vers les leçons
 * de l'aide (`main/main/page/doc.p.php`). Un lien du produit qui en écrit encore une fait passer chaque
 * clic par une redirection, et mène à `/aide` le jour où sa leçon disparaît : le produit vise la leçon
 * par `\learning\HelpUi::url()`.
 *
 * Ce qui s'y prouve :
 * 1. aucune chaîne `'/doc` ni `"/doc` suivie de `/`, `:`, `#` ou d'un guillemet dans le `.php` et le `.js`
 *    suivis, hors tests, sinon les clés de `HelpUi::ADDRESSES` et `HelpUi::ANCHORS`, `main/route.c.php`
 *    qui les recopie à sa régénération, et les cas de `EXEMPT` ;
 * 2. chaque clé citée par `HelpUi::url('<clé>')`, et chaque leçon visée par `ADDRESSES` et `ANCHORS`,
 *    est une clé de `HelpUi::LESSONS`, sans quoi le lien mène à `/aide` sans que rien ne le dise.
 *
 * Hors champ : le texte des formations, en base (`*\/training/content/*.yml` compris), dont les liens
 * vers `/doc/` redirigent comme ceux des sites tiers.
 *
 * Lancement : dev/test package=main file=DocAddressSentinel
 */
class DocAddressSentinelTest extends \Test {

	const PATTERN = '/[\'"](\/doc(?:[\/:#][^\'"]*)?)(?=[\'"])/';

	/**
	 * Les adresses écrites en dur hors de `HelpUi`, chacune avec sa raison.
	 */
	const EXEMPT = [
		'framework/editor/ui/Editor.u.php:/doc/editor' => 'le cadriciel ne dépend pas du package learning, l\'adresse redirige vers la leçon de l\'éditeur',
	];

	public function testNoDocAddress(): void {

		$known = array_merge(array_keys(\learning\HelpUi::ADDRESSES), array_keys(\learning\HelpUi::ANCHORS));

		$found = [];

		foreach(\dev\SentinelLib::getFiles('.php') + \dev\SentinelLib::getFiles('.js') as $file => $path) {

			if(str_ends_with($file, '.t.php') or $file === 'main/route.c.php') {
				continue;
			}

			preg_match_all(self::PATTERN, file_get_contents($path), $matches);

			foreach($matches[1] as $address) {

				if($file === 'main/learning/ui/Help.u.php' and in_array($address, $known, TRUE)) {
					continue;
				}

				$found[$file.':'.$address] = TRUE;

			}

		}

		$new = array_keys(array_diff_key($found, self::EXEMPT));
		$gone = array_keys(array_diff_key(self::EXEMPT, $found));

		$this->assertEquals([], $new, 'adresse de l\'ancienne documentation écrite en dur, la remplacer par \learning\HelpUi::url(\'<clé de la leçon>\') : '.implode(' · ', $new));
		$this->assertEquals([], $gone, 'adresse exemptée que son fichier n\'écrit plus, retirer son entrée de EXEMPT : '.implode(' · ', $gone));

	}

	public function testEveryKeyIsALesson(): void {

		$keys = [];

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			preg_match_all('/HelpUi::url\(\'([a-z0-9-]+)\'/', file_get_contents($path), $matches);

			foreach($matches[1] as $key) {
				$keys[$key][] = $file;
			}

		}

		foreach(\learning\HelpUi::ADDRESSES as $address => $key) {
			if($key !== NULL) {
				$keys[$key][] = 'ADDRESSES '.$address;
			}
		}

		foreach(\learning\HelpUi::ANCHORS as $address => $anchors) {
			foreach($anchors as $anchor => $key) {
				$keys[$key][] = 'ANCHORS '.$address.'#'.$anchor;
			}
		}

		$unknown = [];

		foreach(array_diff_key($keys, \learning\HelpUi::LESSONS) as $key => $places) {
			$unknown[] = $key.' ('.implode(', ', array_unique($places)).')';
		}

		$this->assertEquals([], $unknown, 'clé de leçon absente de HelpUi::LESSONS, l\'y ajouter avec l\'identifiant de sa leçon ou corriger la clé : '.implode(' · ', $unknown));

		$pages = array_keys(array_diff_key(\learning\HelpUi::ANCHORS, \learning\HelpUi::ADDRESSES));

		$this->assertEquals([], $pages, 'page à ancres absente de HelpUi::ADDRESSES, qui seule la sert : '.implode(' · ', $pages));

	}

}
?>
