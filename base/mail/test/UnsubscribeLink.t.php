<?php
namespace mail;

/**
 * Le lien de désinscription d'un mail désigne son destinataire par l'adresse chiffrée (`?input=`),
 * qui fait foi sur `/optIn/{structure}/{checksum}`. Le chiffré est en base64 : collé tel quel dans
 * l'URL, un `+` y arrivait en espace, le déchiffrement échouait, et le destinataire retombait sur
 * le formulaire du lien générique, à retaper son adresse. Un chiffré sur quatre environ porte un `+`.
 *
 * Aucune écriture en base.
 *
 * Lancement : dev/test package=mail file=UnsubscribeLink
 */
class UnsubscribeLinkTest extends \Test {

	public function testInputDecryptsBackToTheRecipient(): void {

		$eStructure = new \structure\Structure(['id' => 1]);

		$plus = 0;

		// Le vecteur d'initialisation est tiré au hasard : quarante adresses laissent une chance sur un
		// demi-million qu'aucun chiffré ne porte de `+`, que l'assertion finale signalerait
		for($i = 0; $i < 40; $i++) {

			$email = 'destinataire'.$i.'@example.org';

			preg_match('/href="([^"]+)"/', ContactUi::unsubscribe($eStructure, $email), $matches);

			parse_str(parse_url(html_entity_decode($matches[1]), PHP_URL_QUERY), $query);

			if(str_contains(rawurldecode(explode('input=', $matches[1])[1]), '+')) {
				$plus++;
			}

			$this->assertEquals($email, \main\CryptLib::decrypt($query['input'], 'mail'), 'le lien de '.$email.' redonne son adresse');

		}

		$this->assertTrue($plus > 0, 'au moins un chiffré porte un +, le cas que le test éprouve');

	}

	/**
	 * Le texte du lien est une phrase, jamais l'adresse : chiffrée, elle fait une chaîne sans espace qui ne se coupe pas,
	 * et l'e-mail s'élargissait à 643 px sur un téléphone de 360 px (relevé le 06/12).
	 */
	public function testLinkTextIsNotTheAddress(): void {

		$eStructure = new \structure\Structure(['id' => 1]);

		$text = html_entity_decode(strip_tags(ContactUi::unsubscribe($eStructure, 'destinataire@example.org')));
		$longest = max(array_map(fn(string $word) => mb_strlen($word), preg_split('/\s+/u', $text)));

		$this->assertTrue($longest < 30, 'aucun mot du pied ne dépasse 30 caractères, le plus long en fait '.$longest);

	}

}
?>
