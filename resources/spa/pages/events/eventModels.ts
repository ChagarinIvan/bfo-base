import type { AxiosError } from 'axios'
import type { ApiErrorResponse, EventProcessingStatus } from '../../api/types'
import { t, type TranslationKey } from '../../i18n'

export function eventErrorMessage(
    exception: unknown,
    fallback: TranslationKey,
): string {
    const response = (exception as AxiosError<ApiErrorResponse>).response
    const code = response?.data?.errors?.[0]?.code

    return code === 'invalid_protocol'
        ? t('spa.errors.invalid_protocol')
        : t(fallback)
}

export function isEventProcessing(
    status: EventProcessingStatus | null | undefined,
): boolean {
    return (
        status === 'parsing' ||
        status === 'identifying' ||
        status === 'fillingBirthYears' ||
        status === 'rebuildingRanks'
    )
}
