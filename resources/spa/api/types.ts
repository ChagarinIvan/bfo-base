export interface User {
    id: number
    name: string | null
    email: string
}

export interface Impression {
    at: string
    by: string
}

export interface Competition {
    id: string
    name: string
    description: string
    from: string
    to: string
    year: number
    mass: boolean
    created?: Impression
    updated?: Impression
}

export interface CupGroup {
    id: string
    name: string
}

export interface Cup {
    id: string
    name: string
    eventsCount: string
    year: number
    type: string
    groups: CupGroup[]
    visible: boolean
    created?: Impression
    updated?: Impression
}

export interface CupSearchQuery {
    ids?: string[]
    year?: number
    name?: string
    visible?: '1' | '0'
    page?: number
    perPage?: number
}

export interface CupFormRequest {
    name: string
    eventsCount: number
    year: number
    type: string
    visible: boolean
}

export interface CupEvent {
    id: string
    cupId: string
    eventId: string
    points: string
    created?: Impression
    updated?: Impression
}

export interface CupEventPoint {
    cupEventId: string
    points: string
    personId: string
    personName: string
    personYear: number
    personClubId: string | null
    time: string
    created?: Impression
    updated?: Impression
}

export interface CupEventPointSearchQuery {
    groupId: string
    name?: string
    page?: number
    perPage?: number
}

export interface CupTableSearchQuery {
    name?: string
    page?: number
    perPage?: number
}

export interface CupTableStage {
    stageId: number
    eventId: string
    date: string
    name: string
}

export interface PaginationHeaders {
    currentPage: number
    perPage: number
    hasNext: boolean
}

export interface CupTableStageCell {
    stageId: number
    points: number | string
    counted: boolean
    distanceId: string
    protocolLineId: string
}

export interface CupTableRow {
    place: number
    personId: string
    personName: string
    personYear: number
    clubName: string
    stages: Record<string, CupTableStageCell>
    totalPoints: string
    averagePoints: string
}

export type CupTable = CupTableRow[]

export interface CupEventContext {
    eventId: string
    cupEventId: string
    cupId: string
    cupName: string
    cupType: string
    groups: CupGroup[]
    href: string
}

export interface CupEventFormRequest {
    eventId: number
    points: number
}

export interface CreateCupEventRequest extends CupEventFormRequest {
    cupId: number
}

export interface CupEventOptionQuery {
    year: number
    notRelatedToCup?: string
    competitionOrEventName?: string
    sortBy?: 'date'
    sort?: 'asc' | 'desc'
    page?: number
    perPage?: number
}

export interface CupEventSearchQuery {
    eventIds?: string[]
    name?: string
    date?: string
    page?: number
    perPage?: number
}

export type CreateCupRequest = CupFormRequest
export type UpdateCupRequest = CupFormRequest

export interface Event {
    id: string
    competitionId: string
    name: string
    description: string
    date: string
    participantsCount: number
    competitionName?: string | null
    processingStatus?: EventProcessingStatus | null
    errorMessage?: string | null
    created?: Impression
    updated?: Impression
}

export type EventProcessingStatus =
    | 'parsing'
    | 'identifying'
    | 'fillingBirthYears'
    | 'rebuildingRanks'
    | 'ready'
    | 'parsingError'
    | 'identifyingError'
    | 'fillingBirthYearsError'
    | 'rebuildingRanksError'

export interface EventFormRequest {
    name: string
    description: string
    date: string
    protocol?: File | null
    url?: string
}

export interface Distance {
    id: string
    eventId: string
    groupName: string
    length: number
    points: number
    disqual: boolean
}

export interface Club {
    id: string
    name: string
    personsCount: number
    created?: Impression
    updated?: Impression
}

export interface Group {
    id: string
    name: string
    distancesCount: number
    created?: Impression
    updated?: Impression
}

export interface ClubOption {
    id: string
    name: string
}

export type RankCalculationReason =
    | 'unknown'
    | 'manual'
    | 'protocol'
    | 'event_results_processed'
    | 'event_results_cleared'
    | 'protocol_person_changed'
    | 'daily'
    | 'refill'
    | 'manual_rank_added'
    | 'manual_rank_removed'

export interface Person {
    id: string
    lastname: string
    firstname: string
    birthday: string | null
    rankId: number
    rankStartedOn?: string | null
    rankFinishedOn?: string | null
    rankActivatedOn?: string | null
    rankCalculatedAt?: string | null
    rankCalculationReason?: RankCalculationReason
    citizenship: string
    clubId: string | null
    created?: Impression
    updated?: Impression
}

export interface PersonFormRequest {
    lastname: string
    firstname: string
    birthday: string | null
    clubId: string | null
    citizenship: string
}

export interface PersonPrompt {
    id: string
    personId: string
    prompt: string
    metaphone: string
    created?: Impression
    updated?: Impression
}

export interface PersonPayment {
    id: string
    personId: string
    year: string
    date: string
    created?: Impression
    updated?: Impression
}

export interface PersonPaymentSearchQuery {
    personId: string
    year?: number
    page?: number
    perPage?: number
}

export interface PersonPaymentRequest {
    date: string
}

export interface PersonRankHistory {
    id: string
    personId: string
    source: 'protocol' | 'manual'
    manualRankId: string | null
    protocolLineId: string | null
    distanceId: string | null
    eventId: string | null
    competitionId: string | null
    rankId: number
    changeType: string
    achievedOn: string
    activatedOn: string | null
    rankActivatedOn?: string | null
    startedOn: string
    finishedOn: string | null
}

export interface PersonRankActivationRequest {
    date: string | null
}

export interface ProtocolLine {
    id: string
    personId: string | null
    serialNumber?: string
    firstname: string
    lastname: string
    distanceId: string
    eventId: string | null
    competitionId: string | null
    competitionName: string | null
    eventName: string | null
    eventDate: string | null
    groupName: string | null
    year: string | null
    time: string | null
    place: string | null
    completeRank: string | null
    club?: string
    clubId?: string | null
    clubName?: string | null
    rank?: string | null
    points?: number | null
    vk?: boolean
    activateRank?: string | null
    created?: Impression
    updated?: Impression
}

export interface ProtocolLineSearchQuery {
    personId?: string
    distanceId?: string
    name?: string
    withClub?: 1
    withEvent?: 1
    withCompetition?: 1
    year?: number
    competitionName?: string
    date?: string
    page?: number
    perPage?: number
}

export interface PersonPromptSearchQuery {
    personId: string
    page?: number
    perPage?: number
}

export interface PersonPromptRequest {
    prompt: string
}

export interface AuthToken {
    token: string
    token_type: string
}

export interface PaginatedApiResponse<T> {
    data: T[]
    headers: Record<string, unknown>
}

export interface CreateCompetitionRequest {
    name: string
    description: string
    from: string
    to: string
    mass: boolean
}

export interface ClubSearchQuery {
    name?: string
    page?: number
    perPage?: number
}

export interface GroupSearchQuery {
    name?: string
    excludeId?: string
    page?: number
    perPage?: number
}

export interface GroupEventsQuery {
    groupId: string
    withCompetition: 1
    competitionName?: string
    year?: number
    date?: string
    page?: number
    perPage?: number
}

export interface UpdateGroupRequest {
    name: string
}

export interface PersonSearchQuery {
    rankStartedOnFrom?: string
    rankStartedOnTo?: string
    rankFinishedOnFrom?: string
    rankFinishedOnTo?: string
    rankActivatedOnFrom?: string
    rankActivatedOnTo?: string
    name?: string
    clubId?: number
    rankId?: number
    birthYear?: number
    page?: number
    perPage?: number
}

export interface CreateClubRequest {
    name: string
}

export type UpdateClubRequest = CreateClubRequest

export type UpdateCompetitionRequest = CreateCompetitionRequest

export interface CompetitionSearchQuery {
    year?: number
    name?: string
    date?: string
    page?: number
    perPage?: number
}

export interface ApiErrorItem {
    code: string
    field?: string
    message: string
}

export interface ApiErrorResponse {
    errors: ApiErrorItem[]
}

export interface ManualPersonRankRequest {
    rankId: number
    achievedOn: string
    activatedOn: string
}
