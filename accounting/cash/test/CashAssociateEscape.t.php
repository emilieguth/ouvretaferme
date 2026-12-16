<?php
namespace cash;

/**
 * Le nom d'un compte d'associé s'affiche en texte dans le champ « Compte associé » d'une dépense privée.
 *
 * Ce nom vient du compte courant de l'associé, donc d'un libellé saisi par la structure, et le champ le
 * rend en bouton radio : `FormUi::radios()` pose le libellé d'une option tel quel, seul `select()`
 * l'échappe. Un compte nommé `<svg onload=…>` exécutait son script chez chaque personne qui ouvrait
 * le formulaire d'une dépense privée.
 *
 * Décor : F1, rendue société le temps de la méthode comme dans `CashAssociate`, cahier à comptes
 * ouvert. Les comptes d'associé sont construits en mémoire, aucun n'est écrit en base.
 *
 * Lancement : dev/test package=cash file=CashAssociateEscape
 */
class CashAssociateEscapeTest extends RegisterFixtureTest {

	const NAMES = [
		'<b>zz</b>Associé',
		'<svg onload=zzXss=1>',
	];

	private \structure\Structure $eStructureInitial;

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function setUp(): void {

		parent::setUp();

		$this->setAdminOnline();

		// La catégorie se pose sur une copie, et tearDown() rend la structure connectée telle qu'il l'a reçue
		$this->eStructureInitial = \structure\Structure::getConnected();

		$eStructure = clone $this->eStructureInitial;
		$eStructure['legalCategory'] = 5499;

		\structure\Structure::setConnected($eStructure);

	}

	public function tearDown(): void {

		\structure\Structure::setConnected($this->eStructureInitial);

		parent::tearDown();

	}

	public function testAssociateAccountNameIsEscaped(): void {

		$eCash = new Cash([
			'register' => $this->createRegisterOpen(hasAccounts: TRUE),
			'source' => Cash::PRIVATE,
			'type' => Cash::DEBIT,
			'date' => \Clock::date(),
			'accountNumber' => NULL,
		]);

		CashLib::fill($eCash);

		if($this->assertDecorPresent($eCash->requireAssociateAccount(), 'une dépense privée de société qui demande un compte d\'associé') === FALSE) {
			return;
		}

		$eCash['cAccount'] = new \Collection([
			new \account\Account(['class' => '45511', 'name' => self::NAMES[0]]),
			new \account\Account(['class' => '45512', 'name' => self::NAMES[1]]),
		]);

		$html = new CashUi()->getAccountsFields(new \util\FormUi(), $eCash);

		foreach(self::NAMES as $name) {
			$this->assertTrue(str_contains($html, encode($name)), 'le compte « '.$name.' » s\'affiche en texte');
			$this->assertFalse(str_contains($html, $name), 'le compte « '.$name.' » ne passe jamais en balise');
		}

	}

}
?>
