const MINOR_UNITS_PER_MAJOR = 100;

function parseAmountToMinorUnits( value ) {

	if ( typeof value !== 'string' ) {
		return null;
	}

	const trimmed = value.trim();

	if ( ! /^\d+$/.test( trimmed ) ) {
		return null;
	}

	const amountMinor = Number.parseInt( trimmed, 10 ) * MINOR_UNITS_PER_MAJOR;

	if ( ! Number.isSafeInteger( amountMinor ) || amountMinor <= 0 ) {
		return null;
	}

	return amountMinor;
}

export {
	parseAmountToMinorUnits,
};
