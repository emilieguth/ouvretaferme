<?php
namespace invoicing;

/**
 * Les notes que le PPF attache à un événement, découpées en messages par Event::getNotes() et rendues
 * lisibles par EventUi::translateNote().
 *
 * Le PPF envoie ces notes en anglais et en texte libre : aucune norme ne les fixe, et le produit
 * les découvre une par une sur l'écran des utilisateurs. Un message inconnu ne doit donc jamais
 * faire tomber l'écran de la facture ni s'y afficher tel quel, mais il doit se signaler, sans quoi
 * il ne se découvre qu'en tombant sur celui d'un utilisateur suivant. C'est ce couple que ce test
 * tient.
 *
 * « invoice <numéro> already received » est arrivé en production le 02/09/2026, sur la facture
 * FA-2026-013 d'une structure.
 *
 * « Facture en doublon (déjà émise / reçue) » est arrivé sur le rejet fr:213 de motif REJ_UNI de la
 * facture 16 d'une structure, le 07/10/2026, relevé en production le 06/11/2026.
 *
 * « invalid peppol address » est arrivé le 16/09/2026, sur un rejet fr:213 de motif ADR_ERR reçu
 * par deux structures : la liste des achats rend une note par ligne, donc la notice
 * repartait à chaque affichage de l'écran des achats.
 *
 * translateNote() est privée : elle est appelée par réflexion plutôt qu'ouverte pour le test,
 * l'écran restant son seul appelant légitime.
 *
 * Lancement : dev/test package=invoicing file=NoteTranslation
 */
class NoteTranslationTest extends \Test {

	private function translate(string $content): string {

		$method = new \ReflectionMethod(EventUi::class, 'translateNote');

		$notes = Event::getNotes(InvoicingSetting::STATUS_REJECTED_BY_PLATFORM, ['notes' => [['contents' => [['content' => $content]]]]]);

		return $notes ? $method->invoke(new EventUi(), $notes[0], FALSE) : '';

	}

	/** Ce qui est traduit ne remonte rien, et le message rendu porte l'information utile. */
	public function testKnownNotesAreTranslated(): void {

		$reported = 0;

		set_error_handler(function() use (&$reported) {
			$reported++;
			return TRUE;
		});

		try {

			$alreadyReceived = $this->translate('invoice FA-2026-013 already received');
			$routingAddress = $this->translate('Routing address validity period has not started yet (valid_from: 2026-10-01)');
			$peppolAddress = $this->translate('invalid peppol address');
			$duplicate = $this->translate('Facture en doublon (déjà émise / reçue)');

		} finally {
			restore_error_handler();
		}

		$this->assertEquals(0, $reported, 'un message traduit ne remonte aucune erreur');

		$this->assertTrue(str_contains($alreadyReceived, 'FA-2026-013'), 'le numéro de facture est repris : '.$alreadyReceived);
		$this->assertTrue(str_contains($alreadyReceived, 'already received') === FALSE, 'le message anglais du PPF a disparu : '.$alreadyReceived);

		$this->assertTrue(str_contains($routingAddress, '01/10/2026'), 'la date d\'activation est reprise : '.$routingAddress);

		$this->assertTrue(str_contains($peppolAddress, 'adresse de facturation électronique'), 'le rejet d\'adressage est nommé : '.$peppolAddress);

		$this->assertTrue(str_contains($duplicate, 'numéro'), 'le doublon dit ce qui est en double : '.$duplicate);

	}

	/**
	 * Un message inconnu est remplacé par un repli et se signale.
	 *
	 * Cette moitié compte autant que l'autre : elle prouve que le signalement sait se déclencher,
	 * sans quoi l'assertion du test précédent serait verte pour la mauvaise raison.
	 */
	public function testUnknownNoteIsReplacedAndReported(): void {

		$content = 'something the PPF has never said before';
		$reported = [];

		$notes = new \ReflectionProperty(EventUi::class, 'reportedMessages');
		$notes->setValue(NULL, []);

		set_error_handler(function($code, $message) use (&$reported) {
			$reported[] = $message;
			return TRUE;
		});

		try {
			$unknown = $this->translate($content);
		} finally {
			restore_error_handler();
		}

		$this->assertDiffer($content, $unknown, 'le message technique du PPF ne s\'affiche pas');
		$this->assertEquals(1, count($reported), 'le message inconnu est signalé');
		$this->assertTrue(str_contains($reported[0], $content), 'le signalement cite le message : '.$reported[0]);

	}

}
?>
