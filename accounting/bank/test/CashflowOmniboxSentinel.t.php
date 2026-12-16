<?php
namespace bank;

/**
 * Test-sentinelle : l'omnibox des opérations bancaires (`ui/CashflowOmnibox.u.php`) porte tout ce
 * que la page lit dans son adresse.
 *
 * `getCriteria()` et `getContext()` doivent couvrir, ensemble, tout ce que la route
 * `/@/banque/operations` lit dans la requête. Un paramètre absent des deux listes n'est ni affiché en
 * jeton ni transporté : la boîte l'efface à chaque geste, puisque chaque jeton posé ou retiré
 * reconstruit l'adresse depuis ces listes. Celui qui ajoutera un filtre à la page n'aura aucune
 * raison d'ouvrir le fichier de l'omnibox, et rien d'autre ne le lui dira.
 *
 * L'inventaire se dérive du source de la page, borné à la route de l'écran : le même fichier porte
 * les actions d'allocation, qui lisent leurs propres paramètres. Les deux sens se comparent : le
 * paramètre lu mais non porté, et la déclaration devenue fausse parce que la page ne le lit plus.
 *
 * Lancement : dev/test package=bank file=CashflowOmniboxSentinel
 */
class CashflowOmniboxSentinelTest extends \Test {

	/**
	 * Ce que la route lit dans la requête sans que la boîte ait à le porter, et pourquoi.
	 *
	 * Un trou déclaré se lit, un trou tu se découvre en production.
	 */
	private const HORS_OMNIBOX = [
		// La pagination repart de zéro dès qu'un filtre bouge : la page 4 d'une recherche qui n'en
		// compte plus qu'une est vide.
		'page',
		// Choisit le compte et réécrit la vue du membre (`MemberLib::setViewCached()`) : un filtre qui le
		// reporterait referait cette écriture à chaque geste. La vue suffit à garder le compte.
		'bankAccount',
		// Où ramène l'import de la bande, venu d'un cahier Stripe ou SumUp : la bande ne s'affiche que
		// sur une recherche vide, donc le premier filtre la retire avec ce qu'elle ramène.
		'importOrigin',
	];

	/**
	 * Tout paramètre que la route lit est porté par la boîte, ou déclaré hors d'elle.
	 */
	public function testEveryParameterOfThePageIsCarriedOrDeclared(): void {

		$lus = $this->parametresLusParLaPage();

		$this->assertTrue(count($lus) > 12, 'la lecture du source trouve bien les paramètres : '.count($lus).' relevés');

		$ui = new CashflowOmniboxUi();
		$portes = array_merge($ui->getCriteria(), $ui->getContext(), self::HORS_OMNIBOX);

		$oublies = array_diff($lus, $portes);

		$this->assertEquals([], array_values($oublies), 'aucun paramètre lu par la page n\'échappe à la boîte, sinon elle l\'efface à chaque geste : '.join(', ', $oublies));

	}

	/**
	 * Et l'inverse : une déclaration devenue fausse parce que le paramètre a disparu de la page.
	 */
	public function testEveryDeclaredParameterIsStillReadByThePage(): void {

		$lus = $this->parametresLusParLaPage();

		$ui = new CashflowOmniboxUi();
		$declares = array_merge($ui->getCriteria(), $ui->getContext(), self::HORS_OMNIBOX);

		$perimes = array_diff($declares, $lus);

		$this->assertEquals([], array_values($perimes), 'aucune déclaration ne survit à la disparition de son paramètre : '.join(', ', $perimes));

	}

	/**
	 * Un critère ne se lit que par `readQuery()`, jamais par `GET()` : c'est ce qui tient le jeton et
	 * la liste d'accord. Une seconde lecture de la même adresse finit toujours par normaliser
	 * autrement (le 2026-09-26, `?amount=abc` filtrait 8 opérations sur 2 216 sans aucun jeton).
	 */
	public function testNoCriterionIsReadBesideTheOmnibox(): void {

		preg_match_all('#(?:GET|REQUEST|get_exists)\(\'([a-zA-Z]+)\'#', $this->sourceDeLaRoute(), $matches);

		$doubles = array_values(array_intersect(array_unique($matches[1]), new CashflowOmniboxUi()->getCriteria()));

		$this->assertEquals([], $doubles, 'aucun critère n\'est relu par GET() à côté de readQuery() : '.join(', ', $doubles));

	}

	/**
	 * Les paramètres que la route de l'écran lit, dérivés de son source et bornés à elle : le même
	 * fichier porte les actions d'allocation, qui lisent leurs propres paramètres.
	 *
	 * Deux formes de lecture comptent : `GET('xxx')` (et `Cashflow::GET('xxx', …)`, `get_exists`) sur
	 * la requête brute, et `$data->omniboxFilters['xxx']` pour ce que la page prend normalisé.
	 *
	 * La route passe ses filtres entiers à `CashflowLib::getSearch()`, que le relevé bancaire partage :
	 * ce que cette méthode lit dans `$filters['xxx']` est lu par la page.
	 */
	private function parametresLusParLaPage(): array {

		preg_match_all('#(?:GET|REQUEST|get_exists)\(\'([a-zA-Z]+)\'|omniboxFilters\[\'([a-zA-Z]+)\'\]#', $this->sourceDeLaRoute(), $matches);
		preg_match_all('#\$filters\[\'([a-zA-Z]+)\'\]#', $this->sourceDeLaRecherche(), $matchesSearch);

		return array_values(array_unique(array_filter(array_merge($matches[1], $matches[2], $matchesSearch[1]))));

	}

	/**
	 * Le corps de `CashflowLib::getSearch()`, s'il est appelé par la route : sans appel, il ne lit rien
	 * pour elle.
	 */
	private function sourceDeLaRecherche(): string {

		if(str_contains($this->sourceDeLaRoute(), 'CashflowLib::getSearch(') === FALSE) {
			return '';
		}

		$source = file_get_contents(\Package::getPath('bank').'/lib/Cashflow.l.php');

		$start = mb_strpos($source, 'public static function getSearch(');
		$end = mb_strpos($source, 'public static function applySearch(');

		if($start === FALSE or $end === FALSE or $end < $start) {
			$this->assertFail('CashflowLib::getSearch() a changé de forme : le test ne sait plus la borner');
			return '';
		}

		return mb_substr($source, $start, $end - $start);

	}

	private function sourceDeLaRoute(): string {

		$source = file_get_contents(\Package::getPath('bank').'/page/cashflow.p.php');

		if($source === FALSE) {
			$this->assertFail('page/cashflow.p.php introuvable : le test ne peut pas dériver son inventaire');
			return '';
		}

		$start = mb_strpos($source, "->get('/@/banque/operations'");
		$end = mb_strpos($source, "->post('query'");

		if($start === FALSE or $end === FALSE or $end < $start) {
			$this->assertFail('la route de l\'écran ou la source de suggestions a changé de forme : le test ne sait plus la borner');
			return '';
		}

		return mb_substr($source, $start, $end - $start);

	}

}
?>
