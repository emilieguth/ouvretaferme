<?php
namespace quotation;

/**
 * Le tableur des fermes d'une collecte, que le réseau reprend hors du logiciel pour leur écrire.
 *
 * Ce qui s'y prouve :
 * 1. le fichier porte les rangées de la section Fermes, dans l'ordre de l'écran : une invitation sans
 *    nom, une ferme qui a envoyé avec sa date, une ferme à la même adresse sans date, une ferme qui
 *    ne contribue pas sans nombre de prix, une réponse sans compte ; une invitation portée par une
 *    autre rangée n'y est pas, comme à l'écran ;
 * 2. la colonne Réponse sépare une ferme sans réponse d'une ferme à la même adresse qu'une autre
 *    qui a envoyé, que la date vide ne sépare pas ;
 * 3. aucune cellule n'est un prix : six colonnes, des textes, une date et un entier ;
 * 4. le fichier est refusé à un membre du réseau et à une collecte d'un autre réseau.
 *
 * Décor : `CommunityDecorTest`. Ses trois fermes partagent une adresse, et la troisième ne contribue
 * pas.
 *
 * Lancement : dev/test package=quotation file=CollectRespondentsSpreadsheet
 */
class CollectRespondentsSpreadsheetTest extends CommunityDecorTest {

	const EMAIL_INVITED = 'zztest.fermes.invitee@example.org';
	const EMAIL_RESPONSE = 'zztest.fermes.sanscompte@example.org';
	const NAME_RESPONSE = 'zzTest fermes sans compte';

	private function getSpreadsheetPath(Collect $eCollect): string {
		return $this->getPath().'/collecte/'.$eCollect['id'].'/fermes/tableur';
	}

	/**
	 * Une collecte en cours, une ferme qui a envoyé, une invitation en attente, une invitation à
	 * l'adresse des fermes et une réponse sans compte.
	 */
	private function seedRespondents(): Collect {

		$eCollect = $this->seedCollect(new \DateTime(\Clock::date())->modify('+10 day')->format('Y-m-d'), TRUE, 'zzTest collecte tableur des fermes');

		// Une confirmation sans auteur serait celle du suivi automatique, que la colonne Réponse ne
		// date pas.
		\user\ConnectionLib::setOnline($this->eUserMember);
		SubmissionLib::confirm($this->producers[self::NAME_PRODUCER_FIRST], new \Collection());
		\user\ConnectionLib::setOnline($this->eUserInitial);

		InvitationLib::create(new Invitation(['community' => $this->eStructureNetwork, 'email' => self::EMAIL_INVITED]));
		InvitationLib::create(new Invitation(['community' => $this->eStructureNetwork, 'email' => 'zztest.entree@example.org']));

		ResponseLib::create(new Response([
			'community' => $this->eStructureNetwork,
			'name' => self::NAME_RESPONSE,
			'email' => self::EMAIL_RESPONSE,
			'legalPostcode' => '69003',
			'organic' => Response::YES,
		]));

		return $eCollect;

	}

	/** Les feuilles que porte le fichier, que l'action détient seule. */
	private function getSheets(\stdClass $data): array {
		return new \ReflectionProperty(\XlsxAction::class, 'sheets')->getValue($data->thrown);
	}

	/**
	 * 1. à 3. Les rangées de l'écran, dans son ordre, avec leur réponse, sans aucun prix.
	 */
	public function testRows(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedRespondents();

		$data = $this->callRoute($this->eUserAdmin, $this->getSpreadsheetPath($eCollect));

		if($this->assertDecorPresent($data->action === \XlsxAction::class, 'le tableur des fermes se télécharge ('.$data->action.')') === FALSE) {
			return;
		}

		$sheets = $this->getSheets($data);

		$this->assertEquals(1, count($sheets), 'une seule feuille');

		$rows = array_values($sheets)[0]['rows'];
		$header = array_shift($rows);

		$this->assertEquals(6, count($header), 'six colonnes : ferme, e-mail, département, réponse, date d\'envoi, nombre de prix');

		$byName = [];

		foreach($rows as $row) {
			$byName[$row[0] ?? $row[1]] = $row;
		}

		$this->assertEquals(
			[NULL, self::EMAIL_INVITED, NULL, NULL, 0],
			[$rows[0][0], $rows[0][1], $rows[0][2], $rows[0][4], $rows[0][5]],
			'l\'invitation en attente vient d\'abord, sans nom ni département ni date'
		);
		$this->assertTrue(str_starts_with((string)$rows[0][3], s("Invitée le {value}", '')), 'et se dit invitée');

		$this->assertFalse(in_array('zztest.entree@example.org', array_column(array_filter($rows, fn(array $row) => $row[0] === NULL), 1), TRUE), 'l\'invitation à l\'adresse des fermes n\'a pas de rangée, elle est la leur');

		$first = $byName[self::NAME_PRODUCER_FIRST] ?? NULL;
		$second = $byName[self::NAME_PRODUCER_SECOND] ?? NULL;
		$silent = $byName[self::NAME_PRODUCER_SILENT] ?? NULL;
		$response = $byName[self::NAME_RESPONSE] ?? NULL;

		if($this->assertDecorPresent($first !== NULL and $second !== NULL and $silent !== NULL and $response !== NULL, 'les trois fermes du décor et la réponse sans compte ont chacune leur rangée') === FALSE) {
			return;
		}

		$this->assertEquals(['zztest.entree@example.org', \Clock::date()], [$first[1], $first[4]], 'la ferme qui a envoyé porte son adresse et sa date d\'envoi');
		$this->assertTrue(str_starts_with((string)$first[3], s("Envoyée le {value}", '')), 'et se dit envoyée');
		$this->assertTrue(is_int($first[5]), 'et son nombre de prix');
		$this->assertEquals([NULL, TRUE], [$second[4], is_int($second[5])], 'la ferme à la même adresse n\'a pas de date, l\'envoi est celui de la première');
		$this->assertEquals([NULL, NULL, NULL], [$silent[3], $silent[4], $silent[5]], 'la ferme qui ne contribue pas n\'a ni réponse, ni date, ni nombre de prix');
		$this->assertEquals([self::EMAIL_RESPONSE, '69', NULL], [$response[1], $response[2], $response[4]], 'la réponse sans compte porte son adresse et son département, sans date');

		// Les deux rangées sans date, que seule la colonne Réponse sépare : une relance sur les
		// dates vides écrirait sinon à une adresse qui a déjà envoyé.
		$this->assertEquals(s("même adresse que {value}", self::NAME_PRODUCER_FIRST), $second[3], 'la ferme à la même adresse nomme la rangée qui a envoyé');
		$this->assertEquals(s("sans réponse"), $response[3], 'la réponse sans compte se dit sans réponse');

		// L'ordre de l'écran : `CommunityUi::getRespondents()` parcourt les invitations, puis les
		// fermes rattachées, puis les réponses, sur les populations que la route a préparées.
		$expected = [];

		foreach($data->cInvitationPending as $eInvitation) {
			$expected[] = $eInvitation['email'];
		}

		foreach($data->cMember as $eStructureProducer) {
			$expected[] = $eStructureProducer['name'];
		}

		foreach($data->cResponse as $eResponse) {
			$expected[] = $eResponse['name'];
		}

		$this->assertEquals($data->eCollect['respondentsScoped'], count($rows), 'autant de rangées que le compteur de la section');
		$this->assertEquals($expected, array_map(fn(array $row) => $row[0] ?? $row[1], $rows), 'dans l\'ordre de la section');

		// Le lien est la seule entrée du fichier : la section le porte dès qu'elle a une rangée.
		$html = new CommunityUi()->getRespondents($this->eStructureNetwork, $data->cMember, $data->cResponse, $data->cInvitationPending, $data->eCollect, $data->eCollect['respondentsTotal'], $data->eCollect['respondentsScoped']);

		$this->assertTrue(str_contains($html, 'href="'.CommunityUi::urlRespondentsSpreadsheet($this->eStructureNetwork, $eCollect).'"'), 'la section porte le lien du tableur');

		foreach($rows as $row) {

			$this->assertEquals(6, count($row), 'une rangée de '.($row[0] ?? $row[1]).' a six cellules');
			$this->assertTrue($row[4] === NULL or preg_match('/^\d{4}-\d{2}-\d{2}$/', $row[4]) === 1, 'sa cinquième cellule est une date ou vide');
			$this->assertTrue($row[5] === NULL or is_int($row[5]), 'sa sixième un nombre de prix ou vide');
			$this->assertEquals([], array_filter($row, is_float(...)), 'et aucune n\'est un montant');

		}

	}

	/**
	 * 4. Le fichier porte les adresses des fermes : il est à l'administrateur du réseau de la
	 * collecte, et à lui seul.
	 */
	public function testRefused(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedRespondents();

		$data = $this->callRoute($this->eUserMember, $this->getSpreadsheetPath($eCollect));

		$this->assertEquals(\NotAllowedAction::class, $data->action, 'refusé à un membre du réseau');

		// La collecte d'un réseau du décor, posée dans la transaction.
		$eCollectOther = new Collect([
			'community' => new \structure\Structure(['id' => \structure\FixtureLib::G3]),
			'name' => 'zzTest collecte d\'un autre réseau',
			'endsAt' => date('Y-m-d', \Clock::shift('+5 days')),
			'requestedAt' => NULL,
		]);

		CollectLib::create($eCollectOther);

		$data = $this->callRoute($this->eUserAdmin, $this->getSpreadsheetPath($eCollectOther));

		$this->assertEquals(\NotExistsAction::class, $data->action, 'refusé pour la collecte d\'un autre réseau');

	}

}
?>
