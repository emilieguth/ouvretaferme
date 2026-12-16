<?php
namespace dev;

/**
 * Le message d'une erreur reste du texte : rien de ce qu'il porte ne remplit une autre colonne du journal.
 *
 * Un message recopie souvent ce que le client envoie, l'en-tête Origin d'un refus de session
 * (`SessionLib`) comme la valeur d'un `NotAllowedAction`. `buildMore()` versait dans l'erreur le JSON
 * qui suivait un « |{ » du message, toute clé encore absente comprise : un client anonyme écrivait
 * une ligne attribuée au compte de son choix. Aucun appelant n'écrivait cette forme.
 *
 * Lancement : dev/test package=dev file=ErrorMessageForge
 */
class ErrorMessageForgeTest extends \Test {

	public function testAMessageFillsNoOtherColumn(): void {

		$message = 'Origin https://x.example|{"user":1,"createdAt":"2000-01-01 00:00:00","mode":"zz"} does not match host';

		$eError = new Error(['message' => $message]);

		new \ReflectionMethod(ErrorPhpLib::class, 'buildMore')->invoke(NULL, $eError);

		$this->assertEquals($message, $eError['message'], 'le message est gardé entier');
		$this->assertFalse($eError->offsetExists('createdAt'), 'le message ne pose pas createdAt');
		$this->assertFalse($eError->offsetExists('mode'), 'le message ne pose pas mode');
		$this->assertFalse($eError->offsetExists('user'), 'le message ne pose pas user, aucun compte n\'étant connecté');

	}

}
?>
