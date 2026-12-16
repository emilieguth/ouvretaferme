<?php
namespace migration;

/**
 * `HistoryLib::getConstatHere()` rend le serveur de `LIME_ENV` et ses seules lignes : une ligne de la
 * production, qu'une copie de la base emporte en dev, ne sort pas sous le nom d'un autre serveur. Un constat
 * remplace une déclaration ou le constat d'un autre texte, jamais celui du même texte.
 *
 * Lancement : dev/test package=migration file=History
 */
class HistoryTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return History::model();
	}

	public function testTheConstatHereGivesOnlyTheRowsOfThisServer(): void {

		$name = '2099-01-01-zz-constat-ici';

		HistoryLib::writeConstat('production', $name, 1, History::PLAYED, str_repeat('b', 40));
		HistoryLib::writeConstat('dev', $name, 2, History::PLAYED, str_repeat('a', 40));

		$constat = HistoryLib::getConstatHere();

		$this->assertEquals('dev', $constat['server']);

		$rows = array_values(array_filter($constat['rows'], fn(array $row) => $row['name'] === $name));

		$this->assertEquals([[2, str_repeat('a', 40)]], array_map(fn(array $row) => [$row['step'], $row['blob']], $rows), 'la ligne de la production ne sort pas en dev');

	}

	/**
	 * Un constat remplace une déclaration, quel que soit son texte, et le constat d'un autre texte du fichier, que
	 * Mycelium ne compte plus : 773aed77eb corrigeait 2026-11-29-nature-des-tiers, et ses étapes constatées sous
	 * l'ancien texte restaient sans ligne qui compte. Le constat du même texte ne se remplace jamais.
	 */
	public function testAConstatReplacesOnlyADeclarationOrAnotherText(): void {

		$name = '2099-01-01-zz-constat-texte';
		[$old, $new] = [str_repeat('a', 40), str_repeat('b', 40)];

		$this->assertEquals(HistoryLib::CONSTAT_NEW, HistoryLib::writeConstat('dev', $name, 1, History::PLAYED, $old));
		$this->assertEquals(HistoryLib::CONSTAT_OVER_TEXT, HistoryLib::writeConstat('dev', $name, 1, History::ALREADY_PLAYED, $new), 'le texte corrigé');
		$this->assertEquals(NULL, HistoryLib::writeConstat('dev', $name, 1, History::PLAYED, $new), 'le même texte');

		HistoryLib::writeDeclaration('dev', $name, 2, $new, 'terminal', 'operateur');
		$this->assertEquals(HistoryLib::CONSTAT_OVER_DECLARATION, HistoryLib::writeConstat('dev', $name, 2, History::ALREADY_PLAYED, $new), 'la déclaration du même texte');

		HistoryLib::writeDeclaration('dev', $name, 3, $old, 'ordre', NULL);
		$this->assertEquals(HistoryLib::CONSTAT_OVER_DECLARATION, HistoryLib::writeConstat('dev', $name, 3, History::ALREADY_PLAYED, $new), 'la déclaration d\'un autre texte');

		// Une ligne d'avant l'empreinte, que le jeu n'écrit plus : posée en direct
		$eHistory = new History(['server' => History::DEV, 'name' => $name, 'step' => 4, 'state' => History::PLAYED, 'blob' => NULL]);
		History::model()->insert($eHistory);
		$this->assertEquals(HistoryLib::CONSTAT_OVER_TEXT, HistoryLib::writeConstat('dev', $name, 4, History::SKIPPED, $new), 'une ligne sans empreinte');

		$cHistory = History::model()
			->select(['step', 'state', 'blob', 'way', 'account'])
			->whereServer(History::DEV)
			->whereName($name)
			->sort(['step' => SORT_ASC])
			->getCollection();

		$this->assertEquals([
			[1, History::ALREADY_PLAYED, $new, NULL, NULL],
			[2, History::ALREADY_PLAYED, $new, NULL, NULL],
			[3, History::ALREADY_PLAYED, $new, NULL, NULL],
			[4, History::SKIPPED, $new, NULL, NULL],
		], $cHistory->makeArray(fn(History $eHistory) => [$eHistory['step'], $eHistory['state'], $eHistory['blob'], $eHistory['way'], $eHistory['account']]));

	}

}
?>
