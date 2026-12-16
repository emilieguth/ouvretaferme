<?php
namespace quotation;

/**
 * Les lignes du journal que le référentiel ne porte pas encore
 * (`QuotationJournalLib::getPending()`, `getUnapplied()`), et celles que la purge garde
 * (`getKept()`), lues par quotation/configure/journalPurge et journalApply.
 *
 * La purge sort en code 2 tant qu'une ligne autre qu'un refus reste à porter : un refus ne
 * s'écrit jamais dans le référentiel, il est toujours en attente. Une fois tout porté, elle
 * retire ce que le référentiel porte et garde les refus, que la revue lit encore. Se tromper
 * ici retire une décision qui manque, rouvre à la revue une graphie refusée, ou bloque pour
 * toujours un journal entièrement appliqué.
 *
 * Test purement unitaire : ni base, ni fichier, le journal et le référentiel sont donnés en
 * mémoire.
 *
 * Lancement : dev/test package=quotation file=JournalPurge
 */
class JournalPurgeTest extends \Test {

	const MAP = [
		[
			'name' => 'Courge spaghetti',
			'sector' => 'VEGETABLE',
			'months' => [8, 9, 10, 11],
			'aliases' => ['Courge spaghetti'],
		],
	];

	public function testRefusalNeverCarried(): void {

		$journal = [
			[QuotationJournalLib::REFUS, '', '', 'courge spaghetti'],
		];

		$this->assertEquals($journal, QuotationJournalLib::getPending($journal, self::MAP), 'un refus reste en attente, même quand sa graphie est un alias du référentiel');

	}

	public function testCarried(): void {

		$journal = [
			[QuotationJournalLib::COTATION, 'courge', 'Courge spaghetti', 'kg'],
			[QuotationJournalLib::RAYON, 'courge', 'Courge spaghetti', 'VEGETABLE'],
			[QuotationJournalLib::SAISON, 'courge', 'Courge spaghetti', '8,9,10,11'],
			[QuotationJournalLib::ALIAS, 'courge', 'Courge spaghetti', 'courge spaghetti'],
			[QuotationJournalLib::RETRAIT, 'courge', 'Courge spaghetti', 'potiron'],
		];

		$this->assertEquals([], QuotationJournalLib::getPending($journal, self::MAP), 'un journal que le référentiel porte entièrement n\'a rien en attente');

	}

	public function testPending(): void {

		$journal = [
			[QuotationJournalLib::COTATION, 'courge', 'Courge butternut', 'kg'],
			[QuotationJournalLib::RAYON, 'courge', 'Courge spaghetti', 'NURSERY'],
			[QuotationJournalLib::SAISON, 'courge', 'Courge spaghetti', '9,10'],
			[QuotationJournalLib::ALIAS, 'courge', 'Courge spaghetti', 'spaghetti vegetale'],
			[QuotationJournalLib::RETRAIT, 'courge', 'Courge spaghetti', 'courge spaghetti'],
		];

		$this->assertEquals($journal, QuotationJournalLib::getPending($journal, self::MAP), 'chaque ligne que le référentiel contredit reste en attente');

	}

	public function testUnapplied(): void {

		$journal = [
			[QuotationJournalLib::REFUS, '', '', 'courge deco'],
			[QuotationJournalLib::ALIAS, 'courge', 'Courge spaghetti', 'courge spaghetti'],
			[QuotationJournalLib::SAISON, 'courge', 'Courge spaghetti', '9,10'],
		];

		$this->assertEquals([], QuotationJournalLib::getUnapplied(array_slice($journal, 0, 2), self::MAP), 'un refus et un alias porté ne laissent rien à appliquer');
		$this->assertEquals([$journal[2]], QuotationJournalLib::getUnapplied($journal, self::MAP), 'une saison que le référentiel contredit reste à appliquer');

	}

	public function testKept(): void {

		$journal = [
			[QuotationJournalLib::COTATION, 'courge', 'Courge spaghetti', 'kg'],
			[QuotationJournalLib::REFUS, '', '', 'courge deco'],
			[QuotationJournalLib::RAYON, 'courge', 'Courge spaghetti', 'VEGETABLE'],
			[QuotationJournalLib::RETRAIT, 'courge', 'Courge spaghetti', 'potiron'],
			[QuotationJournalLib::SAISON, 'courge', 'Courge spaghetti', '8,9,10,11'],
			[QuotationJournalLib::ALIAS, 'courge', 'Courge spaghetti', 'courge spaghetti'],
		];

		$this->assertEquals([$journal[1]], QuotationJournalLib::getKept($journal), 'la purge garde les refus et rien d\'autre, pas même un retrait');

	}

}
?>
