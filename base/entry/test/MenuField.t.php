<?php
namespace entry;

require_once __DIR__.'/../../structure/test/StructureConnectionFixture.php';

/**
 * Le « + » du champ de saisie (HN-B32, planche E1, à l'essai le 2026-10-29) : au bout de la rangée des univers, et en dernière
 * case de la barre du téléphone, il ouvre un éventail de ronds, dont chacun ouvre le champ dans un déroulant.
 *
 * Cinq promesses :
 * - le « + » n'existe que pour un membre qui peut écrire au moins une intention (`EntryLib::getAllowed()`, le droit
 *   de `entry.p.php`), quels que soient l'accueil et l'offre ; sinon le « + » des univers reste ;
 * - les vignettes se rangent pour l'univers de l'écran, le justificatif en tête puis celui qui est ouvert
 *   (`EntryLib::sortCreate()`) ;
 * - une vignette n'existe que pour un verbe que le membre peut écrire, ou pour un geste qui la déclare ;
 * - le champ du déroulant ne propose pas les gestes au repos, que les ronds portent, celui de l'accueil si ;
 * - il ne coûte aucune requête : l'en-tête et la nav, rendus avec ou sans lui, lisent autant ;
 * - un écran qui rend le champ lui-même le prend au déroulant, sans en doubler l'id.
 *
 * Le compte des requêtes lit `Com_select` de la session MySQL, comme `dashboard/test/Create.t.php`.
 * Il est pris sur un second rendu : le premier remplit les mémoïsations des accesseurs.
 *
 * Aucune écriture : comptes et structures viennent du décor (`FixtureLib`).
 *
 * Lancement : dev/test package=entry file=MenuField
 */
class MenuFieldTest extends \Test {

	use \structure\StructureConnectionFixture;

	/** Administratrice de F1. */
	const F1_ADMIN = 'decor.f1.admin@example.org';

	/** Observateur de F1, qui ne saisit pas au planning. */
	const F1_OBSERVER = 'decor.f1.observateur@example.org';

	private \user\User $eUserInitial;
	private \Closure $dashboardInitial;

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->dashboardInitial = \dashboard\DashboardSetting::$enabled;

	}

	public function finalize(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);
		\dashboard\DashboardSetting::$enabled = $this->dashboardInitial;

	}

	public function testCreateUnderRight(): void {

		$template = $this->getTemplate(self::F1_ADMIN);
		$this->assertTrue($this->invoke($template, 'hasEntry'), "l'administratrice n'a pas le « + » du champ");

		$template = $this->getTemplate(self::F1_OBSERVER);
		$this->assertFalse($template->getData()->eStructure->canPlanning(), "le décor donne à l'observateur le droit du planning");
		$this->assertFalse($this->invoke($template, 'hasEntry'), "l'observateur a le « + » du champ");

		\dashboard\DashboardSetting::$enabled = fn(\structure\Structure $eStructure): bool => FALSE;

		try {
			$template = $this->getTemplate(self::F1_ADMIN);
			$this->assertTrue($this->invoke($template, 'hasEntry'), "l'accueil fermé, l'administratrice perd le « + » du champ");
		} finally {
			\dashboard\DashboardSetting::$enabled = $this->dashboardInitial;
		}

	}

	/** Le justificatif passe en tête, puis l'univers ouvert, et les écrans hors des trois univers ont le leur. */
	public function testCreateOrder(): void {

		$keys = ['intervention', 'harvest', 'sale', 'customer', 'proof', 'operation', 'time', 'done'];

		$this->assertEquals(['proof', 'harvest', 'intervention', 'time', 'sale', 'customer', 'operation', 'done'], EntryLib::sortCreate($keys, 'production'), "en production, la récolte après le justificatif");
		$this->assertEquals(['proof', 'sale', 'harvest', 'intervention', 'time', 'customer', 'operation', 'done'], EntryLib::sortCreate($keys, 'commercialisation'), "en commercialisation, la vente après le justificatif");
		$this->assertEquals(['proof', 'sale', 'harvest', 'intervention', 'time', 'customer', 'operation', 'done'], EntryLib::sortCreate($keys, 'accounting'), "en comptabilité, le justificatif d'abord");
		$this->assertEquals(['proof', 'sale', 'harvest', 'intervention', 'time', 'customer', 'operation', 'done'], EntryLib::sortCreate($keys, NULL), "sur l'accueil, la vente après le justificatif");
		$this->assertEquals(EntryLib::sortCreate($keys, NULL), EntryLib::sortCreate($keys, 'settings'), "les réglages rangent comme l'accueil");
		$this->assertEquals(['sale', 'harvest'], EntryLib::sortCreate(['harvest', 'sale'], 'commercialisation'), "une clé absente ne s'invente pas");

	}

	/**
	 * L'administratrice de F1 a toutes les vignettes, rangées pour l'univers de l'écran ; l'intervention propose ses
	 * deux verbes, le justificatif ouvre son écran de dépôt, et les gestes qui ne sont ni des verbes ni des vignettes
	 * (un client, une écriture) n'en sont pas.
	 */
	public function testVignettesFollowSection(): void {

		$template = $this->getTemplate(self::F1_ADMIN);

		$allowed = array_keys(EntryLib::getAllowed($template->getData()->eStructure));
		$gestures = $this->invoke($template, 'getGestures');

		$this->assertEquals(['harvest', 'time', 'done', 'intervention', 'sale'], $allowed, "le décor permet tous les verbes à l'administratrice");

		$expected = [
			'production' => ['proof', 'harvest', 'intervention', 'time', 'sale'],
			'commercialisation' => ['proof', 'sale', 'harvest', 'intervention', 'time'],
			'accounting' => ['proof', 'sale', 'harvest', 'intervention', 'time'],
			'settings' => ['proof', 'sale', 'harvest', 'intervention', 'time'],
		];

		foreach($expected as $section => $keys) {

			$vignettes = $this->getVignettes($gestures, $allowed, $section);

			$this->assertEquals($keys, array_keys($vignettes), "les vignettes de ".$section);

		}

		$vignettes = $this->getVignettes($gestures, $allowed, 'production');

		$this->assertEquals(['data-intention' => 'harvest'], $vignettes['harvest']['attributes'], "la récolte pose son verbe");
		$this->assertEquals(['intention:intervention:'.\series\Task::TODO, 'intention:done'], array_column(json_decode($vignettes['intervention']['attributes']['data-intentions'], TRUE), 'value'), "l'intervention propose une intervention à faire, ouverte sur cet état, et une intervention faite");
		$this->assertEquals(['href' => $gestures['accounting']['proof'][2]], $vignettes['proof']['attributes'], "le justificatif est le lien de son écran de dépôt");

	}

	/** Un verbe que le membre ne peut pas écrire n'a pas de vignette, et l'intervention n'ouvre que ce qu'il peut. */
	public function testVignettesFollowRights(): void {

		$template = $this->getTemplate(self::F1_ADMIN);
		$gestures = $this->invoke($template, 'getGestures');

		$vignettes = $this->getVignettes($gestures, ['harvest', 'done'], 'production');

		$this->assertEquals(['proof', 'harvest', 'intervention'], array_keys($vignettes), "ni temps ni vente sans leur droit");
		$this->assertEquals(['data-intention' => 'done'], $vignettes['intervention']['attributes'], "sans le droit de créer une intervention, la vignette pose l'intervention faite");

		unset($gestures['accounting']);

		$this->assertEquals(['harvest', 'intervention'], array_keys($this->getVignettes($gestures, ['harvest', 'done'], 'production')), "sans le geste de la comptabilité, pas de justificatif");

	}

	/**
	 * Le déroulant du « + » porte toujours le champ, accueil compris : la page en a un seul `#entry-omnibox`, l'id que
	 * `entry.js` et les ronds visent.
	 */
	public function testFieldInCreate(): void {

		$template = $this->getTemplate(self::F1_ADMIN);
		$this->assertEquals(1, substr_count($this->invoke($template, 'getEntryCreate'), 'id="entry-omnibox"'), "le déroulant porte le champ");

	}

	/** Le « + » ne lit rien que le menu ne lisait déjà pour le sien. */
	public function testCreateCostsNoQuery(): void {

		$closed = $this->countHeader(FALSE);
		$open = $this->countHeader(TRUE);

		$this->assertEquals($closed, $open, "l'en-tête et la nav lisent autant avec le « + » du champ qu'avec celui des univers");

	}

	/**
	 * La croix du champ du « + » n'efface que la frappe, jetons gardés (HN-B54) : le champ porte
	 * `util-omnibox-typing`, que `entry.js` lit pour n'effacer que le texte, et non `util-omnibox-restart`, que la
	 * case d'un jour de récolte garde pour recommencer sa récolte (`HarvestCell::testFieldPostsCell()`).
	 */
	public function testFieldKeepsTokens(): void {

		$eStructure = new \structure\Structure(['id' => \structure\FixtureLib::F1]);

		$html = new EntryUi()->getMenu($eStructure);
		$this->assertEquals(1, preg_match('/class="util-omnibox [^"]*entry-field/', $html), 'le champ est rendu');
		$this->assertEquals(0, preg_match('/class="util-omnibox [^"]*util-omnibox-restart/', $html), 'la croix du champ ne recommence pas la phrase');
		$this->assertEquals(1, preg_match('/class="util-omnibox [^"]*util-omnibox-typing/', $html), 'elle n\'efface que la frappe, que `entry.js` lit sur `util-omnibox-typing`');

	}

	/**
	 * La ligne d'import vient en tête de la liste au repos d'une intention qui en propose une (`IntentionUi::hasAttach()`),
	 * mais Entrée garde la première réponse à la question : la ligne porte `explicit`, que `UtilOmnibox.enter()` saute
	 * quand rien n'est sous le curseur, et la liste au repos ne pose aucun curseur. Le décor de F1 ouvre l'import.
	 */
	public function testAttachNotTakenByEnter(): void {

		$eStructure = $this->getTemplate(self::F1_ADMIN)->getData()->eStructure;

		$cElement = new \Collection();
		$reading = EntryLib::read($eStructure, 'vente ', [], $cElement);

		/** @var class-string<IntentionLib> $intention */
		$intention = EntryLib::getIntentions()[$reading['intention']];
		$cElement = $intention::getShown($eStructure, $reading, EntryLib::findObjects($cElement, $reading['pending']));

		$attach = $intention::getAttach($eStructure);
		$this->assertTrue($attach !== NULL, 'le décor de F1 n\'ouvre pas l\'import de la vente');

		$explicit = fn(array $results) => array_keys(array_filter($results, fn(array $result) => ($result['explicit'] ?? FALSE) === TRUE));
		$cursor = fn(array $results) => array_filter($results, fn(array $result) => ($result['cursor'] ?? FALSE) === TRUE);

		$results = EntryUi::getResults($eStructure, $reading, $cElement, [], attach: $attach);

		$this->assertEquals('attach', $results[0]['value'], 'la ligne d\'import n\'est pas en tête');
		$this->assertEquals([0], $explicit($results), 'Entrée prendrait une autre ligne que l\'import, ou l\'import lui-même');
		$this->assertEquals([], $cursor($results), 'la liste au repos pose un curseur');

		$results = EntryUi::getResults($eStructure, $reading, $cElement, []);

		$this->assertEquals([], $explicit($results), 'sans import, une ligne échappe à Entrée');
		$this->assertEquals([], $cursor($results), 'sans import, la liste au repos pose un curseur');

	}

	private function getVignettes(array $gestures, array $allowed, string $section): array {

		$keys = array_merge(array_keys(EntryLib::getIntentions()), ...array_map(array_keys(...), array_values($gestures)));

		return EntryUi::getVignettes($gestures, $allowed, EntryLib::sortCreate($keys, $section));

	}

	private function countHeader(bool $entry): int {

		$template = $this->getTemplate(self::F1_ADMIN, $entry);
		$this->invoke($template, 'getHeader');
		$this->invoke($template, 'getNav');

		$template = $this->getTemplate(self::F1_ADMIN, $entry);

		$before = $this->countSelects();
		$this->invoke($template, 'getHeader');
		$this->invoke($template, 'getNav');

		return $this->countSelects() - $before;

	}

	private function countSelects(): int {
		return (int)\structure\Structure::model()->pdo()->query('SHOW SESSION STATUS LIKE "Com_select"')->fetch()['Value'];
	}

	/**
	 * Un gabarit garni de ce que `Page.l.php` charge pour le compte, sur F1. Sans `$entry`, il rend le même écran sans
	 * le « + » du champ, que l'administratrice a toujours : c'est le témoin du compte des requêtes.
	 */
	private function getTemplate(string $email, bool $entry = TRUE): \StructureTemplate {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

		if($eUser->empty()) {
			throw new \Exception('Compte '.$email.' introuvable : monte le décor par dev/test package=structure file=Fixture');
		}

		\user\ConnectionLib::setOnline($eUser);

		$data = new \stdClass();
		$data->isLogged = TRUE;
		$data->eUserOnline = $eUser;
		$data->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(\structure\FixtureLib::F1)
			->get();

		// Ouverte comme la page d'une structure l'ouvre (`StructureLib::load()`) avant de rendre son gabarit, et les
		// structures du compte lues comme `Page.l.php` les lit, sous la dérogation qui borne leurs fonctionnalités à ses adhésions
		$this->openStructure($data->eStructure);
		$data->ccStructureUser = \structure\StructureLib::getOnline();
		\structure\FeatureLib::memorizeFromStructures($data->ccStructureUser);
		$data->nStructureUser = $data->ccStructureUser->countByDepth();
		$data->hasLearning = FALSE;
		$data->hasCommunityHome = FALSE;
		$data->notificationsUnseen = [];

		$template = $entry ? new \StructureTemplate() : new class extends \StructureTemplate {
			protected function hasEntry(): bool {
				return FALSE;
			}
		};
		$template->setData($data);

		return $template;

	}

	/** Les méthodes du gabarit sont `protected`, comme dans `dashboard/test/Create.t.php`. */
	private function invoke(\StructureTemplate $template, string $method, mixed ...$arguments): mixed {
		return new \ReflectionMethod($template, $method)->invoke($template, ...$arguments);
	}

}
?>
