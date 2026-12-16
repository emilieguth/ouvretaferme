<?php
namespace help;

class MessageUi {

	/**
	 * Le texte d'un message, ses adresses web rendues cliquables. Le texte se découpe avant d'être
	 * encodé : chercher l'adresse dans le texte encodé lui ferait avaler une entité (`&lt;`) collée à
	 * sa fin. Une ponctuation finale (« voir https://….fr. ») reste hors du lien.
	 */
	public static function getContent(Message $eMessage): string {

		$parts = preg_split('#(https?://[^\s<>"]*[^\s<>".,;:!?)\]])#u', $eMessage['content'], flags: PREG_SPLIT_DELIM_CAPTURE);

		$content = '';

		foreach($parts as $position => $part) {
			$content .= ($position % 2 === 1) ? '<a href="'.encode($part).'" target="_blank">'.encode($part).'</a>' : encode($part);
		}

		return nl2br($content);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Message::model()->describer($property, [
			'content' => s("Votre message"),
		]);

		switch($property) {

			case 'content' :
				$d->field = 'textarea';
				$d->attributes['rows'] = 5;
				break;

		}

		return $d;

	}

}
?>
