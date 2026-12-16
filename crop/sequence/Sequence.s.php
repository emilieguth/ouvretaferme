<?php
namespace sequence;

class SequenceSetting extends \Settings {

	const MIN_WEEK_MINUS_1 = 26;
	const MIN_WEEK_PLUS_1 = 26;
	const MAX_SEASON_STOP = 100;

	// Le décalage d'un coup en semaines, dans un sens ou dans l'autre : d'une intervention, de l'itinéraire entier ou
	// d'une copie (FlowLib::shift())
	const SHIFT_MAX = 26;

}

?>
