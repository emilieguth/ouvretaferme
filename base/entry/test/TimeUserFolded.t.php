<?php
namespace entry;

/**
 * Au téléphone, les puces « Par » d'un temps ou d'une coche se replient (HN-B151, décidé le 2026-11-14) : « Vous »
 * reste en vue, la personne retenue à côté, et le reste attend « Choisir une autre personne ». Le bureau ne change
 * pas : la famille ne se replie qu'au plein écran posé en bas (`foldedBottom`, `UtilOmnibox.render()`).
 *
 * L'équipe est fabriquée sans base : seuls comptent sa taille, qui saisit et la personne retenue.
 *
 * Lancement : dev/test package=entry file=TimeUserFolded
 */
class TimeUserFoldedTest extends \Test {

	private const ID = 990000;

	private \user\User $eUserBefore;

	public function setUp(): void {

		$this->eUserBefore = \user\ConnectionLib::getOnline();

		\user\ConnectionLib::setOnline($this->getUser(0));

	}

	public function tearDown(): void {
		\user\ConnectionLib::setOnline($this->eUserBefore);
	}

	/**
	 * Une équipe de `$count` personnes, qui saisit en tête comme l'équipe du temps la rend.
	 */
	private function getTeam(int $count): \Collection {

		$cUser = new \Collection();

		for($position = 0; $position < $count; $position++) {
			$cUser[self::ID + $position] = $this->getUser($position);
		}

		return $cUser;

	}

	private function getUser(int $position): \user\User {

		return new \user\User([
			'id' => self::ID + $position,
			'firstName' => 'Prénom'.$position,
			'lastName' => 'Nom'.$position,
		]);

	}

	private function getResults(\Collection $cUser, \user\User $eUser, array $chosen = []): array {

		return TimeIntentionUi::getUserResults([
			'cUser' => $cUser,
			'eUser' => $eUser,
			'usersFolded' => TimeIntentionLib::isUsersFolded($cUser, $eUser, $chosen),
		]);

	}

	/**
	 * Neuf personnes, celle qui saisit retenue : « Vous » seul en vue, le reste derrière la ligne qui déplie, au
	 * plein écran du bas seulement.
	 */
	public function testTeamFoldsOnYou(): void {

		$results = $this->getResults($this->getTeam(9), $this->getUser(0));

		$this->assertEquals(9, count($results), 'une puce par personne, la famille garde toute l\'équipe');
		$this->assertEquals(9, count(array_filter($results, fn(array $result) => isset($result['folded']))), 'repliée derrière la ligne qui déplie');
		$this->assertEquals(array_fill(0, 9, TRUE), array_column($results, 'foldedBottom'), 'au plein écran du bas seulement');
		$this->assertEquals(['user:'], $this->getShown($results), '« Vous » seul en vue');

	}

	/**
	 * La personne reprise de la saisie précédente reste à côté de « Vous » : elle est retenue, « Vous » est gardé.
	 */
	public function testChosenStaysBesideYou(): void {

		$results = $this->getResults($this->getTeam(9), $this->getUser(4));

		$this->assertEquals(['user:', 'user:'.(self::ID + 4)], $this->getShown($results), '« Vous » et la personne retenue en vue');
		$this->assertEquals([FALSE, TRUE], [$results[0]['selected'], $results[4]['selected']], 'la personne retenue l\'est, pas « Vous »');

	}

	/**
	 * Ouverte, la famille ne se replie plus jusqu'à ce que le champ reparte de zéro (`chosen`).
	 */
	public function testUnfoldedStaysUnfolded(): void {

		$results = $this->getResults($this->getTeam(9), $this->getUser(4), ['tool', 'user']);

		$this->assertEquals([], array_filter($results, fn(array $result) => isset($result['folded'])), 'ouverte, aucune puce ne dit la famille repliée');
		$this->assertEquals([], array_filter($results, fn(array $result) => isset($result['kept']) or isset($result['foldedBottom'])), 'ni ce qu\'elle garderait en vue');

	}

	/**
	 * Une seule personne en réserve se montre, comme la réserve d'une famille : la ligne qui la déplierait
	 * prendrait sa place.
	 */
	public function testSingleReserveIsShown(): void {

		$this->assertFalse(TimeIntentionLib::isUsersFolded($this->getTeam(2), $this->getUser(0), []), 'deux personnes, « Vous » retenu');
		$this->assertTrue(TimeIntentionLib::isUsersFolded($this->getTeam(3), $this->getUser(0), []), 'trois personnes, « Vous » retenu : deux en réserve');
		$this->assertFalse(TimeIntentionLib::isUsersFolded($this->getTeam(3), $this->getUser(1), []), 'trois personnes, une autre retenue : une seule en réserve');
		$this->assertTrue(TimeIntentionLib::isUsersFolded($this->getTeam(4), $this->getUser(1), []), 'quatre personnes, une autre retenue : deux en réserve');

	}

	/**
	 * Les valeurs que la famille repliée garde en vue (`UtilOmnibox.render()`, `isHidden`) : retenues ou gardées.
	 */
	private function getShown(array $results): array {
		return array_values(array_column(array_filter($results, fn(array $result) => $result['selected'] or $result['kept']), 'value'));
	}

}
?>
