<?php
namespace invoicing;

/**
 * Les notes que le PPF joint à un événement de facture, rendues lisibles pour l'utilisateur.
 *
 * Elles arrivent en texte libre, tantôt en anglais tantôt en français, et dans le vocabulaire de
 * l'annuaire du PPF (« ligne d'adressage », « matricule_plateforme ») plutôt que dans celui du
 * produit. translateNote() les reconnaît par motif ; ce qu'elle ne reconnaît pas est remplacé par
 * un repli et signalé, faute de quoi un message répandu ne se découvrirait qu'en tombant sur
 * l'écran d'un utilisateur - ce qui est arrivé le 07/09/2026 sur « Aucune ligne d'adressage ».
 *
 * Un rejet pour non-conformité (fr:213, motif REJ_SEMAN) est d'une autre nature : il cite une règle
 * de la norme, dont l'énoncé français est un référentiel fermé (BusinessRuleUi). Il arrive avec
 * l'énoncé anglais et le chemin XPath du noeud fautif, dont ni l'un ni l'autre ne se montrent.
 *
 * La déclaration ci-dessous est l'inventaire des messages réellement reçus, relevé le 07/09/2026
 * sur les 77 bases de dev qui portent des événements, complété le 09/09/2026 par le rejet BR-CO-14
 * d'une structure, puis par les notes signalées en production depuis. ⚠️ La dev ne porte
 * qu'une partie du parc : d'autres formes existent en production.
 *
 * Lancement : dev/test package=invoicing file=EventNote
 */
class EventNoteTest extends \Test {

	/**
	 * Les messages mesurés, et ce que l'utilisateur doit en lire.
	 *
	 * La valeur n'est pas le libellé attendu mais un fragment qui doit s'y trouver : le test tient
	 * l'inventaire des cas reconnus, pas la rédaction, qui doit pouvoir être retouchée sans le
	 * faire tomber.
	 */
	private const NOTES = [
		'Routing address validity period has not started yet (valid_from: 2026-09-01)' => 'activation le',
		'invoice FA44 already received' => 'FA44',
		'Directory line matricule_plateforme (0054) does not match expected matricule (0022)' => '0022',
		"Aucune ligne d'adressage pour l'identifiant 000000067" => '000000067',
		"Aucun compte avec ce SIRET n'existe: 00000007500010" => '00000007500010',
		"Destinataire inconnu dans l'annuaire : 0009=00000002600013" => "l'annuaire pour le SIRET 00000002600013",
		"Destinataire inconnu dans l'annuaire : 0225=000000026_STD" => "l'annuaire pour l'identifiant 000000026_STD",
		'Aucun validateur de trouvé pour ce format de fichier' => 'Factur-X, UBL ou CII',
		'invalid file: invalid profile in XMP got MINIMUM' => 'MINIMUM',
		'invalid file: missing ConformanceLevel in XMP' => 'ne déclarent pas le profil',
	];

	/** Le rejet reçu par une structure le 09/09/2026, dans sa forme d'origine. */
	private const REJECTION = "[BR-CO-14]-Invoice total VAT amount (BT-110) = Σ VAT category tax amount (BT-117). at /*:CrossIndustryInvoice[namespace-uri()='urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100'][1]/*:SupplyChainTradeTransaction[namespace-uri()='urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100'][1]";

	/** Chaque message de l'inventaire est traduit, et sa donnée utile survit à la traduction. */
	public function testKnownNotesAreTranslated(): void {

		foreach(self::NOTES as $content => $fragment) {

			$translated = $this->translate($content);

			$this->assertDiffer($content, $translated, 'traduit : '.$content);
			$this->assertTrue(
				str_contains($translated, $fragment),
				'la donnée « '.$fragment.' » est conservée : '.$translated
			);

		}

	}

	/**
	 * Un rejet de conformité rend l'énoncé français de la règle, sans rien du document d'origine.
	 *
	 * Le XPath compte autant que l'anglais : il désigne un noeud d'un fichier que le lecteur n'a pas,
	 * et il pesait à lui seul 800 des 900 caractères affichés avant ce test.
	 */
	public function testRejectionRendersTheFrenchRule(): void {

		$translated = $this->translate(self::REJECTION);

		$this->assertTrue(str_contains($translated, 'BR-CO-14'), 'la règle est nommée : '.$translated);
		$this->assertTrue(str_contains($translated, 'Montant total de TVA'), 'son énoncé français est rendu : '.$translated);
		$this->assertTrue(str_contains($translated, 'Invoice total VAT') === FALSE, 'l\'énoncé anglais a disparu : '.$translated);
		$this->assertTrue(str_contains($translated, 'CrossIndustryInvoice') === FALSE, 'le XPath a disparu : '.$translated);

	}

	/**
	 * Une règle Peppol se traduit comme une règle de la norme, sans se signaler.
	 * Forme reçue par une structure le 25/09/2026, sur une facture d'achat passée par Peppol.
	 */
	public function testPeppolRuleIsTranslated(): void {

		$content = "[PEPPOL-EN16931-R120]-Invoice line net amount MUST equal (Invoiced quantity * (Item net price/item price base quantity) + Sum of invoice line charge amount - sum of invoice line allowance amount at /*:Invoice[namespace-uri()='urn:oasis:names:specification:ubl:schema:xsd:Invoice-2'][1]/*:InvoiceLine[namespace-uri()='urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2'][2]";

		$reported = $this->reported(fn() => $this->translated = $this->translate($content));

		$this->assertTrue(str_contains($this->translated, 'PEPPOL-EN16931-R120'), 'la règle est nommée : '.$this->translated);
		$this->assertTrue(str_contains($this->translated, 'montant net'), 'son énoncé français est rendu : '.$this->translated);
		$this->assertTrue(str_contains($this->translated, 'Invoice line') === FALSE, 'l\'énoncé anglais a disparu : '.$this->translated);
		$this->assertEquals([], $reported, 'et rien ne remonte');

	}

	/**
	 * Le profil déclaré dans les métadonnées XMP est repris tel que la plateforme le cite, y compris
	 * quand son nom porte une espace : MINIMUM est le seul reçu (02/11/2026), mais
	 * BASIC WL et EN 16931 sont aussi des profils Factur-X.
	 */
	public function testXmpProfileIsQuoted(): void {

		$reported = $this->reported(fn() => $this->translated = $this->translate('invalid file: invalid profile in XMP got BASIC WL'));

		$this->assertTrue(str_contains($this->translated, 'BASIC WL'), 'le profil est repris en entier : '.$this->translated);
		$this->assertTrue(str_contains($this->translated, 'fournisseur'), 'le geste est dit : '.$this->translated);
		$this->assertEquals([], $reported, 'et rien ne remonte');

	}

	/**
	 * Des métadonnées XMP sans profil, reçues deux fois le 07/12/2026 : le refus vise le fichier du
	 * fournisseur, Ouvretaferme écrivant le profil dans chaque Factur-X qu'il émet.
	 */
	public function testMissingXmpProfileIsTranslated(): void {

		$reported = $this->reported(fn() => $this->translated = $this->translate('invalid file: missing ConformanceLevel in XMP'));

		$this->assertTrue(str_contains($this->translated, 'Anomalie') === FALSE, 'le message est reconnu : '.$this->translated);
		$this->assertTrue(str_contains($this->translated, 'fournisseur'), 'le geste est dit : '.$this->translated);
		$this->assertEquals([], $reported, 'et rien ne remonte');

	}

	/** Un résumé s'en tient au code : l'énoncé de la norme est parfois un paragraphe entier. */
	public function testSummaryKeepsOnlyTheRuleCode(): void {

		$translated = $this->translate(self::REJECTION, summary: TRUE);

		$this->assertTrue(str_contains($translated, 'BR-CO-14'), 'la règle est nommée : '.$translated);
		$this->assertTrue(str_contains($translated, 'Montant total de TVA') === FALSE, 'sans son énoncé : '.$translated);

	}

	/**
	 * Une règle absente du référentiel reste explicite, et se signale.
	 *
	 * Le cas n'est pas théorique : les règles nationales du référentiel Peppol (DE-R, NL-R…) ne sont
	 * pas reprises, et un fournisseur de ces pays peut être rejeté sur elles.
	 */
	public function testUnknownRuleIsNamedAndReported(): void {

		$reported = $this->reported(fn() => $this->translated = $this->translate('[BR-XX-99]-Something the standard has never required. at /*:CrossIndustryInvoice'));

		$this->assertTrue(str_contains($this->translated, 'BR-XX-99'), 'la règle est nommée : '.$this->translated);
		$this->assertTrue(str_contains($this->translated, 'CrossIndustryInvoice') === FALSE, 'sans le XPath : '.$this->translated);
		$this->assertEquals(1, count($reported), 'et signalée une fois');
		$this->assertTrue(str_contains($reported[0], 'BR-XX-99'), 'le signalement cite la règle : '.$reported[0]);

	}

	/**
	 * Un message inconnu est remplacé par un repli, et signalé.
	 *
	 * Les deux moitiés comptent autant l'une que l'autre : sans le repli l'écran rendrait le message
	 * technique du PPF tel quel, sans le signalement un message répandu resterait illisible sans que
	 * personne ne l'apprenne.
	 */
	public function testUnknownNoteIsReplacedAndReported(): void {

		$content = 'Message que le PPF n\'a jamais envoyé';

		$reported = $this->reported(fn() => $this->translated = $this->translate($content));

		$this->assertDiffer($content, $this->translated, 'le message technique ne s\'affiche pas');
		$this->assertTrue($this->translated !== '', 'un repli le remplace : '.$this->translated);
		$this->assertEquals(1, count($reported), 'et il est signalé une fois');
		$this->assertTrue(str_contains($reported[0], $content), 'le signalement porte le message : '.$reported[0]);

	}

	/**
	 * L'intitulé du modèle du PPF, reçu seul en guise de note sur le rejet ADR_ERR d'une structure
	 * le 25/09/2026, ne dit rien : il ne s'affiche pas, et ne se signale pas comme un message inconnu.
	 */
	public function testPlaceholderNoteIsDropped(): void {

		$reported = $this->reported(fn() => $this->assertEquals([], $this->translateAll('DESCRIPTION'), 'la note de modèle ne rend aucun message'));

		$this->assertEquals([], $reported, 'et ne remonte aucune erreur');

		$messages = $this->translateAll("DESCRIPTION\ninvoice FA44 already received");

		$this->assertEquals(1, count($messages), 'une vraie note à côté reste traduite');
		$this->assertTrue(str_contains($messages[0], 'FA44'), $messages[0] ?? '');

	}

	/**
	 * Un autre intitulé du même modèle, reçu seul en guise de note par une structure et signalé
	 * le 31/10/2026.
	 */
	public function testTextPlaceholderNoteIsDropped(): void {

		$reported = $this->reported(fn() => $this->assertEquals([], $this->translateAll('TEXT'), 'la note de modèle ne rend aucun message'));

		$this->assertEquals([], $reported, 'et ne remonte aucune erreur');

		$messages = $this->translateAll("TEXT\ninvoice FA44 already received");

		$this->assertEquals(1, count($messages), 'une vraie note à côté reste traduite');
		$this->assertTrue(str_contains($messages[0], 'FA44'), $messages[0] ?? '');

	}

	/**
	 * La note d'un règlement est écrite par l'outil du vendeur, pas par le PPF : elle s'affiche telle
	 * quelle. Reçue par une structure le 14/10/2026, elle sortait en « Anomalie signalée par la
	 * plateforme » sur un règlement reçu, et remontait en erreur à chaque affichage de la facture.
	 */
	public function testPaymentNoteIsShownAsWritten(): void {

		$content = 'Payment received via Chargebee';

		foreach([InvoicingSetting::STATUS_PAYMENT_SENT, InvoicingSetting::STATUS_CASHED] as $status) {

			$reported = $this->reported(fn() => $this->assertEquals([$content], $this->noteMessages($status, $content), 'la note de '.$status.' est rendue telle quelle'));

			$this->assertEquals([], $reported, 'et ne remonte aucune erreur sur '.$status);

		}

		// Contrôle du contrôle : la même note sur un rejet de la plateforme reste un message du PPF inconnu
		$reported = $this->reported(fn() => $this->assertDiffer([$content], $this->noteMessages(InvoicingSetting::STATUS_REJECTED_BY_PLATFORM, $content), 'la note d\'un rejet passe par la traduction'));

		$this->assertEquals(1, count($reported), 'et se signale');

	}

	/** Le même message ne se signale qu'une fois par requête, quel que soit le nombre d'affichages. */
	public function testSameNoteIsReportedOnce(): void {

		$content = 'Message répété que le PPF n\'a jamais envoyé';

		$reported = $this->reported(function() use ($content) {
			$this->translate($content);
			$this->translate($content);
			$this->translate($content);
		});

		$this->assertEquals(1, count($reported), 'trois affichages, un signalement');

	}

	/**
	 * Une règle française nomme aussi le champ fautif, et son énoncé se poursuit sur des lignes indentées.
	 * Forme reçue sur le bac à sable SuperPDP le 13/09/2026 (facture électronique 1122 de la structure 7).
	 */
	public function testFrenchRuleOnSeveralLines(): void {

		$content = "[BR-FR-CO-07/BT-9] : La date d’échéance (BT-9), si présente, doit être postérieure ou égale à la date de facture (BT-2),\n        sauf si la facture est de type acompte (386, 500, 503) ou si le cadre de facturation (BT-23) est B2, S2 ou M2.\n        Valeurs actuelles : Date facture = \"2026-09-13\", Date échéance = \"2026-08-04\", Type = \"380\", Cadre = \"B1\". at /*:Invoice[namespace-uri()='urn:oasis:names:specification:ubl:schema:xsd:Invoice-2'][1]";

		$messages = $this->translateAll($content);

		$this->assertEquals(1, count($messages), 'un énoncé sur trois lignes reste un seul message');
		$this->assertTrue(str_contains($messages[0], 'BR-FR-CO-07'), 'la règle est nommée : '.$messages[0]);
		$this->assertTrue(str_contains($messages[0], 'Anomalie') === FALSE, 'la règle est reconnue : '.$messages[0]);

	}

	/** Un rejet cite autant de règles qu'il en a trouvé, une par ligne. */
	public function testEveryLineIsTranslated(): void {

		$messages = $this->translateAll(self::REJECTION."\n[BR-CO-15]-Invoice total amount with VAT. at /*:CrossIndustryInvoice");

		$this->assertEquals(2, count($messages), 'une ligne, un message');
		$this->assertTrue(str_contains($messages[0], 'BR-CO-14'), 'la première règle : '.$messages[0]);
		$this->assertTrue(str_contains($messages[1], 'BR-CO-15'), 'la seconde règle : '.$messages[1]);

	}

	/**
	 * ⚠️ Un motif ne doit pas attraper le message d'un autre.
	 *
	 * Ils sont éprouvés dans l'ordre du if/else : un motif trop large masquerait les suivants sans
	 * qu'aucun signalement ne le dise, la traduction restant plausible.
	 */
	public function testPatternsDoNotOverlap(): void {

		foreach(self::NOTES as $content => $fragment) {

			$matches = 0;

			foreach(self::NOTES as $other => $otherFragment) {
				if($other !== $content and str_contains($this->translate($other), $fragment)) {
					$matches++;
				}
			}

			$this->assertEquals(0, $matches, 'aucun autre message ne rend « '.$fragment.' »');

		}

	}

	/** Le message rendu par le dernier appel encadré par reported(). */
	private string $translated = '';

	/**
	 * Les erreurs remontées pendant l'appel, la garde anti-répétition remise à zéro d'abord.
	 *
	 * Sans cette remise à zéro, l'ordre des tests déciderait du résultat : la garde est statique et
	 * survit d'un test à l'autre dans le même processus.
	 */
	private function reported(\Closure $call): array {

		$notes = new \ReflectionProperty(EventUi::class, 'reportedMessages');
		$notes->setValue(NULL, []);

		$reported = [];

		set_error_handler(function($code, $message) use (&$reported) {
			$reported[] = $message;
			return TRUE;
		});

		try {
			$call();
		} finally {
			restore_error_handler();
		}

		return $reported;

	}

	/**
	 * Une note du PPF découpée en messages par Event::getNotes(), comme l'écran et l'API la lisent, puis
	 * traduite message par message. translateNote() est privée : elle n'a pas d'appelant hors de son UI.
	 */
	private function translateAll(string $content, bool $summary = FALSE): array {

		$method = new \ReflectionMethod(EventUi::class, 'translateNote');

		$notes = Event::getNotes(InvoicingSetting::STATUS_REJECTED_BY_PLATFORM, ['notes' => [['contents' => [['content' => $content]]]]]);

		return array_map(fn($note) => $method->invoke(new EventUi(), $note, $summary), $notes);

	}

	/** getNoteMessages() est privée : elle reçoit le détail d'un événement tel que la plateforme le rend. */
	private function noteMessages(string $status, string $content): array {

		$method = new \ReflectionMethod(EventUi::class, 'getNoteMessages');

		return $method->invoke(new EventUi(), $status, ['notes' => [['contents' => [['content' => $content]]]]], FALSE);

	}

	private function translate(string $content, bool $summary = FALSE): string {

		return $this->translateAll($content, $summary)[0] ?? '';

	}

}
?>
