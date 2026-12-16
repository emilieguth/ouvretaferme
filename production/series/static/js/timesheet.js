document.delegateEventListener('input', '.timesheet-time-field input[name="timeAddHour"], .timesheet-time-field input[name="timeAddMinute"]', function(e) {
	Timesheet.updateInputTime(e.target.firstParent('.timesheet-time-field'));
});

document.delegateEventListener('focusin', '.timesheet-time-field input[name="timeAddHour"], .timesheet-time-field input[name="timeAddMinute"]', function(e) {
	Timesheet.updateFocusInTime(e.target);
});

document.delegateEventListener('focusout', '.timesheet-time-field input[name="timeAddHour"], .timesheet-time-field input[name="timeAddMinute"]', function(e) {
	Timesheet.updateFocusOutTime(e.target);
});

class Timesheet {

	static updateInputTime(wrapper) {

		const hour = wrapper.qs('input[name="timeAddHour"]');
		const minute = wrapper.qs('input[name="timeAddMinute"]');

		if(
			hour.matches(':focus') &&
			hour.value != ''
		) {

			if(minute.value === '') {
				minute.value = '00';
			}

		}

		if(
			minute.matches(':focus') &&
			minute.value != ''
		) {

			if(hour.value === '') {
				hour.value = '0';
			}

		}

		this.updateRealTime(wrapper);

	}

	static updateFocusInTime(target) {

		target.setAttribute('placeholder', target.value);
		target.value = '';

	}

	static updateFocusOutTime(target) {

		if(target.value === '') {
			target.value = target.getAttribute('placeholder');
		}

		this.format(target);

		target.setAttribute('placeholder', '--');

		this.updateRealTime(target.firstParent('.timesheet-time-field'));

	}

	static updateRealTime(wrapper) {

		const time = wrapper.qs('input[name="timeAdd"]');
		const sign = (wrapper.dataset.sign === '+') ? 1 : -1;

		const hour = wrapper.qs('input[name="timeAddHour"]');

		const minute = wrapper.qs('input[name="timeAddMinute"]');

		const hourValue = parseInt(hour.value);
		const minuteValue = parseInt(minute.value);

		if(isNaN(hourValue) === false && isNaN(minuteValue) === false) {
			time.value = sign * (hourValue + minuteValue / 60);
		} else {
			time.value = '';
		}

	}

	static format(target) {

		if(target.value.startsWith('-') || isNaN(parseInt(target.value))) {
			target.value = '';
		}

		if(target.value.length >= 2) {
			target.value = target.value.slice(0, 2);
		}

		if(target.matches('[name="timeAddMinute"]') &&target.value.length === 1) {
			target.value = '0' + target.value;
		}

	}

}