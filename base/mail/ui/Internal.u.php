<?php
namespace mail;

/**
 * Le gabarit des e-mails que le produit adresse à l'équipe.
 *
 * Troisième famille, à côté de \main\MailSoftwareUi qui écrit à un utilisateur et de
 * \main\MailStructureUi qui habille ce qu'une ferme envoie à ses clients. Elle existe parce
 * que ces messages n'ont ni le même destinataire ni les mêmes obligations : personne à
 * rassurer, rien à vendre, aucune mention légale à porter.
 *
 * D'où les deux écarts avec le gabarit du produit :
 * - pas de pied de page. Renvoyer l'équipe vers la documentation et lui rappeler que
 *   l'adresse ne reçoit pas de réponse n'a aucun sens.
 * - un repère « Interne » dans l'en-tête. Ces messages arrivent dans les mêmes boîtes que
 *   ceux du produit, souvent avec un objet qui leur ressemble ; le repère évite de lire
 *   une notification d'équipe comme un message parti à un client.
 *
 * Les blocs et la coquille viennent de \main\MailBlockUi, les contraintes du canal y sont
 * expliquées.
 */
class InternalUi extends \main\MailBlockUi {

	const ACCENT = '#1d4b53';
	const TINT_RULE = '#b7c5c8';

	/**
	 * Assemble un e-mail interne et rend le triplet attendu par SendLib::setContent().
	 *
	 * $facts porte les métadonnées uniques (structure, demandeur, date), $items une liste
	 * de paires où un même libellé peut revenir, des documents joints par exemple.
	 *
	 * @return [string, string, string] sujet, corps texte, corps HTML
	 */
	public static function format(
		string $title,
		string $content = '',
		?array $facts = NULL,
		?array $items = NULL,
		?string $itemsLabel = NULL,
		?string $quote = NULL,
		?string $buttonLabel = NULL,
		?string $buttonUrl = NULL
	): array {

		$rows = self::getBrand();
		$parts = [];

		if($content !== '') {
			$rows .= self::getContent($content);
			$parts[] = self::getTextBlock($content);
		}

		if($facts !== NULL) {
			$rows .= self::getFacts($facts);
			$parts[] = join("\n", array_map(fn($label, $value) => '- '.self::getTextLabel($label).' : '.self::getTextLabel($value), array_keys($facts), $facts));
		}

		if($items !== NULL) {

			$rows .= self::getItems($items, $itemsLabel);

			$part = ($itemsLabel === NULL) ? '' : self::getTextLabel($itemsLabel)."\n";
			$part .= join("\n", array_map(fn(array $item) => '- '.self::getTextLabel($item[0]).' : '.self::getTextLabel($item[1]), $items));

			$parts[] = $part;

		}

		if($quote !== NULL) {
			$rows .= self::getQuote($quote);
			$parts[] = self::getTextBlock($quote);
		}

		if($buttonLabel !== NULL) {
			$rows .= self::getButton($buttonLabel, $buttonUrl, NULL, TRUE);
			$parts[] = self::getTextLabel($buttonLabel)."\n".$buttonUrl;
		}

		return [$title, join("\n\n", array_filter($parts, fn(string $part) => $part !== '')), self::getHtml($rows)];

	}

	protected static function getItems(array $items, ?string $label): string {

		$h = '<tr><td style="padding: 4px 24px 20px 24px;">';
			$h .= self::getItemsTable($items, $label);
		$h .= '</td></tr>';

		return $h;

	}

	/**
	 * La barre de marque, doublée du repère qui dit que le message ne sort pas de chez nous.
	 *
	 * Le repère est du texte et non une image : il doit rester lisible quand le client de
	 * messagerie bloque les images, ce qui est justement le cas des boîtes internes.
	 */
	protected static function getBrand(): string {

		$logo = \Lime::getUrl().\Asset::getPath('main', 'logo.png', 'image');
		$name = \L::getVariable('siteName');

		$h = '<tr><td style="padding: 16px 24px; border-bottom: 1px solid '.self::RULE.';">';

			$h .= '<table width="100%" cellpadding="0" cellspacing="0" border="0"><tr>';

				$h .= '<td valign="middle">';
					$h .= '<img src="'.encode($logo).'" width="174" height="24" alt="'.encode($name).'" style="display: block; border: 0; width: 174px; height: 24px; font-family: '.self::FONT.'; font-size: 17px; line-height: 24px; font-weight: bold; color: '.self::ACCENT.'; text-decoration: none;"/>';
				$h .= '</td>';

				$h .= '<td valign="middle" align="right">';
					$h .= '<span style="font-family: '.self::FONT.'; font-size: 11px; line-height: 16px; font-weight: bold; letter-spacing: 0.08em; text-transform: uppercase; color: #7b908c;">'.s("Interne").'</span>';
				$h .= '</td>';

			$h .= '</tr></table>';

		$h .= '</td></tr>';

		return $h;

	}

}
?>
