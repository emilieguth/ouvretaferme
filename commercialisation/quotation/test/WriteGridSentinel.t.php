<?php
namespace quotation;

/**
 * La grille d'une écriture est-elle encore celle du formulaire qui l'envoie ?
 *
 * `ResponseLib::updatePrices()` ferme toute cotation de la grille reçue dont le champ est vide,
 * et ne peut pas distinguer « la ferme a vidé la case » de « la case n'était pas dans la
 * grille ». La grille d'un POST doit donc être celle que le formulaire a rendue, et non celle
 * que le réseau donnerait au même instant : une collecte close entre les deux instants
 * l'élargit et efface des prix que la ferme n'a jamais vus, une collecte ouverte entre les deux
 * la rétrécit et jette ceux qu'elle vient de saisir. Mesuré le 2026-10-01 sur la réponse 11570
 * du réseau 6325 : sept prix ouverts avant, cinq après, sans geste ni message.
 *
 * `CollectLib::getForWrite()` porte ce contrat et des tests l'éprouvent dans ses trois cas. Ce
 * que ces tests ne peuvent pas voir, c'est un appelant qui s'en passe : celui qui ajoutera une
 * étape au tunnel dans six mois construira sa grille comme il lui semblera naturel, c'est-à-dire
 * avec la collecte de l'affichage, et le paquet entier restera vert. D'où cette sentinelle, qui
 * ne vérifie aucun comportement mais un **inventaire** : qui construit une grille de réponse, et
 * à travers quoi.
 *
 * Elle compare dans les deux sens, l'appelant apparu qui n'est pas déclaré et la déclaration
 * devenue fausse parce que l'appelant a disparu, et **compte** les appels de chaque fichier
 * plutôt que de les reconnaître : un second appel ajouté sous le premier est exactement la forme
 * du défaut. Le code fait foi, la déclaration se corrige.
 *
 * Deux choses qu'elle ne voit pas, pour qu'on ne lui fasse pas confiance au-delà. Elle contrôle
 * qu'un appel **cite** le résolveur, pas qu'il s'en remette à lui : une ternaire qui le place
 * d'un côté et la collecte d'affichage de l'autre la satisferait, et c'est à `Collect`
 * d'éprouver les trois cas. Et elle lit le PHP par une expression régulière, juste sur les deux
 * formes d'aujourd'hui ; le précédent du dépôt pour une lecture plus sûre est l'analyseur
 * lexical de `structure/test/CrossDatabaseJoinSentinel.t.php`.
 *
 * Lancement : dev/test package=quotation file=WriteGridSentinel
 */
class WriteGridSentinelTest extends \Test {

	/**
	 * Les appelants de production de `ResponseLib::getQuotations()`, leur nombre d'appels, et ce
	 * que chacun construit.
	 *
	 * Un seul existe, et c'est ce qui rend le contrat tenable : la grille se construit une fois.
	 * Un appel de plus se déclare ici, et il passe par `getForWrite()` comme le premier, sinon
	 * il rouvre l'effacement de prix sans qu'aucun test ne rougisse.
	 */
	const CALLERS = [
		'commercialisation/quotation/page/response.p.php' => [1, 'le tunnel public, seul endroit où une grille de réponse se construit'],
	];

	/**
	 * La méthode à travers laquelle une grille se résout, et elle seule.
	 *
	 * Elle est nommée ici et non décrite : un motif qui citerait les variables ou l'ordre des
	 * arguments de l'appel rougirait sur un renommage sans conséquence, et le geste qui le
	 * reverdit est de baisser la déclaration, c'est-à-dire de tuer la sentinelle sur la seule
	 * entrée qui comptait.
	 */
	const RESOLVER = 'CollectLib::getForWrite(';

	public function testEveryCallerOfTheGridIsDeclared(): void {

		$found = self::getCalls();

		$undeclared = array_diff(array_keys($found), array_keys(self::CALLERS));
		$gone = array_diff(array_keys(self::CALLERS), array_keys($found));

		$this->assertEquals([], array_values($undeclared), 'appelant de ResponseLib::getQuotations() non déclaré dans CALLERS : le code fait foi, et les deux gestes vont dans cet ordre, faire passer sa grille par '.self::RESOLVER.') puis ajouter sa ligne ici, parce que le déclarer sans l\'y faire passer laisse rouge testEveryGridIsResolvedThroughTheLib() et rouvre l\'effacement de prix : '.implode(', ', $undeclared));
		$this->assertEquals([], array_values($gone), 'appelant déclaré dans CALLERS qui a disparu du code : le code fait foi, retirer sa ligne de la déclaration : '.implode(', ', $gone));

		$counted = [];

		foreach(self::CALLERS as $path => [$calls, $reason]) {

			if(isset($found[$path]) and count($found[$path]) !== $calls) {
				$counted[] = $path.' ('.count($found[$path]).' appel(s) pour '.$calls.' déclaré(s))';
			}

		}

		$this->assertEquals([], $counted, 'nombre d\'appels à ResponseLib::getQuotations() différent de ce que CALLERS déclare : un appel ajouté sous un autre est la forme même du défaut, donc le relire d\'abord, le faire passer par '.self::RESOLVER.') ensuite, et ne monter le nombre qu\'en dernier, sinon testEveryGridIsResolvedThroughTheLib() reste rouge : '.implode(', ', $counted));

	}

	/**
	 * Ce qui garde la lecture, et non le code lu : la sentinelle doit voir autant d'appels que le
	 * fichier en nomme, sinon elle juge moins de code qu'elle ne le croit, et elle le tait.
	 */
	public function testTheReadingSeesEveryCall(): void {

		$calls = self::getCalls();
		$swallowed = [];

		foreach(self::getOccurrences() as $path => $occurrences) {

			if(count($calls[$path] ?? []) !== $occurrences) {
				$swallowed[] = $path.' ('.count($calls[$path] ?? []).' lu(s) pour '.$occurrences.' nommé(s))';
			}

		}

		$this->assertEquals([], $swallowed, 'cette sentinelle ne voit pas tous les appels qu\'elle devrait juger, et c\'est sa lecture qui est en défaut, pas la page : corriger l\'extraction de getCalls() avant de conclure quoi que ce soit sur '.implode(', ', $swallowed));

	}

	public function testEveryGridIsResolvedThroughTheLib(): void {

		$bypassing = [];

		foreach(self::getCalls() as $path => $calls) {

			foreach($calls as $index => $arguments) {

				if(str_contains($arguments, self::RESOLVER) === FALSE) {
					$bypassing[] = $path.' (appel '.($index + 1).')';
				}

			}

		}

		$this->assertEquals([], $bypassing, 'grille de réponse construite sans passer par '.self::RESOLVER.') : la collecte de l\'affichage n\'est pas celle d\'une écriture, et la différence efface des prix que personne n\'a vus : '.implode(', ', $bypassing));

	}

	/**
	 * Les appels de production à `ResponseLib::getQuotations()`, fichier par fichier, avec le
	 * texte de leurs arguments.
	 *
	 * Le nom qualifié, et non `getQuotations(` nu : deux autres méthodes du paquet le portent,
	 * qui ne construisent pas la grille d'une réponse.
	 */
	private static function getCalls(): array {

		$calls = [];

		foreach(self::getSources() as $file => $source) {

			if(preg_match_all('/ResponseLib::getQuotations\((.*?)\);/s', $source, $matches) > 0) {
				$calls[$file] = $matches[1];
			}

		}

		return $calls;

	}

	/**
	 * Le nombre d'appels que le nom seul donne, sans lire leurs arguments.
	 *
	 * Il sert à contrôler la lecture par expression régulière elle-même : un appel qui n'est pas
	 * une instruction complète n'a pas de `);` à lui, et la capture non gourmande court alors
	 * jusqu'à celui de l'appel suivant, en avalant les deux. Le relecteur l'a obtenu le
	 * 2026-10-01 avec un `foreach(ResponseLib::getQuotations(…, $data->eCollect) as …)` posé
	 * avant le bon appel : une seule capture, qui portait le résolveur du second, et une grille
	 * bâtie sur la collecte d'affichage dormant dans la page, sentinelle verte.
	 */
	private static function getOccurrences(): array {

		$occurrences = [];

		foreach(self::getSources() as $file => $source) {

			if(substr_count($source, 'ResponseLib::getQuotations(') > 0) {
				$occurrences[$file] = substr_count($source, 'ResponseLib::getQuotations(');
			}

		}

		return $occurrences;

	}

	private static function getSources(): array {

		$sources = [];

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(str_starts_with($file, 'commercialisation/quotation/') === FALSE or str_contains($file, '/test/')) {
				continue;
			}

			$sources[$file] = file_get_contents($path);

		}

		return $sources;

	}

}
?>
