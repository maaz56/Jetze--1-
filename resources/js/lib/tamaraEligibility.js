/**
 * Country calling codes whose mobile numbers may use Tamara (KSA, UAE,
 * Bahrain, Kuwait, Oman). Mirrors TamaraService::normalizePhone(); the
 * backend still enforces it.
 */
const TAMARA_PHONE_CODES = ["971", "966", "973", "965", "968"];

/** Whether Tamara should be offered for this customer mobile number. */
export function isTamaraEligiblePhone(phone) {
    let digits = String(phone ?? "").replace(/\D+/g, "");
    if (digits.startsWith("00")) digits = digits.slice(2);

    return TAMARA_PHONE_CODES.some((code) => {
        if (!digits.startsWith(code)) return false;

        const subscriberLength = digits.length - code.length;
        return subscriberLength >= 8 && subscriberLength <= 9;
    });
}
