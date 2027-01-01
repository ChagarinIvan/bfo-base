// @vitest-environment happy-dom

import { flushPromises, mount } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import Select from 'primevue/select'
import { afterEach, describe, expect, it, vi } from 'vitest'
import type { Distance } from '../../api/types'
import ActionButton from '../../components/actions/ActionButton.vue'
import EventViewPage from './EventViewPage.vue'

const {
    auth,
    deleteEvent,
    getCompetition,
    getCupEventContexts,
    getEvent,
    getEventDistances,
    getPersonProtocolLines,
    route,
} = vi.hoisted(() => ({
    auth: { isAuthenticated: false },
    deleteEvent: vi.fn(),
    getCompetition: vi.fn(),
    getCupEventContexts: vi.fn().mockResolvedValue([]),
    getEvent: vi.fn(),
    getEventDistances: vi.fn(),
    getPersonProtocolLines: vi.fn(),
    route: { params: { eventId: '42' }, query: {}, hash: '' },
}))

vi.mock('../../api/competitions', () => ({ getCompetition }))
vi.mock('../../api/cups', () => ({ getCupEventContexts }))
vi.mock('../../api/events', () => ({
    getEvent,
    deleteEvent,
}))
vi.mock('../../api/distances', () => ({ getEventDistances }))
vi.mock('../../api/protocolLines', () => ({ getPersonProtocolLines }))
vi.mock('../../api/users', () => ({ getUsers: vi.fn().mockResolvedValue([]) }))
vi.mock('../../stores/auth', () => ({
    useAuthStore: () => auth,
}))
vi.mock('vue-router', () => ({
    RouterLink: { props: ['to'], template: '<a :href="to"><slot /></a>' },
    useRoute: () => route,
    useRouter: () => ({ replace: vi.fn() }),
}))

function mockEventDistances(distances: Distance[]): void {
    getEvent.mockReset().mockResolvedValue({
        id: '42',
        competitionId: '9',
        name: 'Этап',
        description: 'Апісанне',
        date: '2026-05-10',
        participantsCount: 0,
    })
    getCompetition.mockResolvedValue({ id: '9', name: 'Спаборніцтва' })
    getEventDistances.mockReset().mockResolvedValue(distances)
    getPersonProtocolLines.mockReset().mockResolvedValue({
        data: [],
        headers: {
            'x-pagination-current-page': '1',
            'x-pagination-per-page': '100',
            'x-pagination-has-next': 'false',
        },
    })
}

describe('event view page', () => {
    afterEach(() => {
        auth.isAuthenticated = false
        route.query = {}
        route.hash = ''
        vi.useRealTimers()
    })

    it('loads the selected distance and renders public event result links', async () => {
        getEvent.mockResolvedValue({
            id: '42',
            competitionId: '9',
            name: 'Этап',
            description: 'Апісанне',
            date: '2026-05-10',
            participantsCount: 1,
        })
        getEventDistances.mockResolvedValue([
            {
                id: '7',
                eventId: '42',
                groupName: 'M21',
                length: 2600,
                points: 26,
                disqual: false,
            },
        ])
        getCompetition.mockResolvedValue({
            id: '9',
            name: 'Кубак Беларусі',
            description: '',
            from: '2026-05-10',
            to: '2026-05-10',
            year: 2026,
            mass: false,
        })
        getPersonProtocolLines.mockResolvedValue({
            data: [
                {
                    id: '11',
                    personId: '5',
                    serialNumber: '1',
                    firstname: 'Ян',
                    lastname: 'Іваноў',
                    distanceId: '7',
                    eventId: null,
                    competitionId: null,
                    competitionName: null,
                    eventName: null,
                    eventDate: null,
                    groupName: null,
                    year: '2000',
                    time: '00:42:00',
                    place: '1',
                    completeRank: null,
                    club: 'Клуб',
                    clubId: '8',
                    clubName: 'Клуб',
                    rank: 'I',
                    points: 100,
                    vk: false,
                    activateRank: '2025-04-13',
                },
            ],
            headers: {
                'x-pagination-current-page': '1',
                'x-pagination-per-page': '100',
                'x-pagination-has-next': 'false',
            },
        })

        const wrapper = mount(EventViewPage, {
            global: { plugins: [PrimeVue] },
        })
        await flushPromises()

        expect(getPersonProtocolLines).toHaveBeenCalledWith({
            distanceId: '7',
            name: undefined,
            withClub: 1,
            page: 1,
            perPage: 100,
        })
        expect(wrapper.find('a[href="/app/persons/5"]').exists()).toBe(true)
        expect(wrapper.find('a[href="/app/clubs/8"]').exists()).toBe(true)
        expect(wrapper.find('a[href="/app/competitions/9"]').text()).toBe(
            'Кубак Беларусі',
        )
        expect(wrapper.find('.competition-details-card').exists()).toBe(true)
        expect(
            wrapper
                .find('.competition-details-info')
                .classes('details-info--with-actions'),
        ).toBe(false)
        expect(wrapper.find('.filter-card').exists()).toBe(true)
        expect(wrapper.find('.listing-table__filters--sticky').exists()).toBe(
            true,
        )
        expect(wrapper.find('.events-table').exists()).toBe(true)
        expect(wrapper.findComponent(Select).props()).toMatchObject({
            filter: true,
            filterMatchMode: 'contains',
        })
        expect(wrapper.get('.event-distance-parameters').text()).toBe(
            'Даўжыня: 2,6 км · 26 КП',
        )
        expect(wrapper.text()).not.toContain('Кубкі')
        expect(wrapper.text()).not.toContain('Рэдагаваць')
        expect(wrapper.text()).not.toContain('Актывацыя разраду')
    })

    it('uses the standard styled action for assigning a participant', async () => {
        auth.isAuthenticated = true

        const wrapper = mount(EventViewPage, {
            global: { plugins: [PrimeVue] },
        })
        await flushPromises()

        const assignAction = wrapper
            .findAllComponents(ActionButton)
            .find((action) => action.props('label') === 'Прызначыць удзельніка')

        expect(assignAction?.props()).toMatchObject({
            icon: 'pi pi-user-plus',
            severity: 'success',
        })
        expect(wrapper.text()).not.toContain('Актывацыя разраду')
        expect(
            wrapper
                .find('.competition-details-info')
                .classes('details-info--with-actions'),
        ).toBe(true)
    })

    it('shows a confirmed delete control for an authenticated user', async () => {
        auth.isAuthenticated = true
        deleteEvent.mockResolvedValue(undefined)

        const wrapper = mount(EventViewPage, {
            global: { plugins: [PrimeVue] },
        })
        await flushPromises()

        const remove = wrapper
            .findAllComponents(ActionButton)
            .find((action) => action.props('label') === 'Выдаліць')

        expect(remove?.props()).toMatchObject({
            icon: 'pi pi-trash',
            severity: 'danger',
        })
        await remove?.trigger('click')
        expect(document.body.textContent).toContain('Выдаліць этап?')
    })

    it('filters protocol lines after three characters without requiring Enter', async () => {
        vi.useFakeTimers()

        const wrapper = mount(EventViewPage, {
            global: { plugins: [PrimeVue] },
        })
        await flushPromises()
        getPersonProtocolLines.mockClear()

        await wrapper.find('#event-name-filter').setValue('Ів')

        expect(wrapper.text()).toContain('Увядзіце не менш за 3 сімвалы.')
        expect(getPersonProtocolLines).toHaveBeenCalledWith({
            distanceId: '7',
            name: undefined,
            withClub: 1,
            page: 1,
            perPage: 100,
        })

        getPersonProtocolLines.mockClear()

        await wrapper.find('#event-name-filter').setValue('Іва')
        await vi.advanceTimersByTimeAsync(299)
        expect(getPersonProtocolLines).not.toHaveBeenCalled()

        await vi.advanceTimersByTimeAsync(1)
        await flushPromises()

        expect(getPersonProtocolLines).toHaveBeenCalledWith({
            distanceId: '7',
            name: 'Іва',
            withClub: 1,
            page: 1,
            perPage: 100,
        })
    })

    it('selects the linked distance and scrolls to the protocol line anchor', async () => {
        vi.useFakeTimers()
        const scrollIntoView = vi.fn()
        Object.defineProperty(Element.prototype, 'scrollIntoView', {
            configurable: true,
            value: scrollIntoView,
        })
        route.query = { distanceId: '7' }
        route.hash = '#11'

        const wrapper = mount(EventViewPage, {
            attachTo: document.body,
            global: { plugins: [PrimeVue] },
        })
        await flushPromises()
        await vi.advanceTimersByTimeAsync(50)

        expect(getPersonProtocolLines).toHaveBeenLastCalledWith({
            distanceId: '7',
            name: undefined,
            withClub: 1,
            page: 1,
            perPage: 100,
        })
        expect(document.getElementById('protocol-line-11')).not.toBeNull()
        expect(
            document.getElementById('protocol-line-11')?.scrollIntoView,
        ).toBe(scrollIntoView)
        expect(scrollIntoView).toHaveBeenCalledWith({
            behavior: 'smooth',
            block: 'center',
        })
        expect(
            document
                .getElementById('protocol-line-11')
                ?.closest('td')
                ?.classList.contains('protocol-line-anchor-highlight'),
        ).toBe(true)

        await vi.advanceTimersByTimeAsync(1800)
        expect(
            document
                .getElementById('protocol-line-11')
                ?.closest('td')
                ?.classList.contains('protocol-line-anchor-highlight'),
        ).toBe(false)
        wrapper.unmount()
    })

    it('polls a transitional protocol every five seconds and stops at ready', async () => {
        vi.useFakeTimers()
        auth.isAuthenticated = true
        getEvent.mockReset()
        getEventDistances.mockReset()
        getEventDistances.mockResolvedValueOnce([]).mockResolvedValueOnce([
            {
                id: '7',
                eventId: '42',
                groupName: 'M21',
                length: 10,
                points: 100,
                disqual: false,
            },
        ])
        getEvent
            .mockResolvedValueOnce({
                id: '42',
                competitionId: '9',
                name: 'Этап',
                description: 'Апісанне',
                date: '2026-05-10',
                participantsCount: 1,
                processingStatus: 'fillingBirthYears',
            })
            .mockResolvedValueOnce({
                id: '42',
                competitionId: '9',
                name: 'Этап',
                description: 'Апісанне',
                date: '2026-05-10',
                participantsCount: 1,
                processingStatus: 'ready',
            })

        const wrapper = mount(EventViewPage, {
            global: { plugins: [PrimeVue] },
        })
        await flushPromises()

        expect(wrapper.text()).toContain('Запаўняюцца гады нараджэння')
        expect(wrapper.find('.p-progressspinner').exists()).toBe(true)
        expect(wrapper.find('.event-distance-parameters').exists()).toBe(false)
        expect(
            wrapper
                .get('.competition-details-card .event-processing-badge')
                .text(),
        ).toBe('Filling Birth Years')
        expect(wrapper.text()).not.toContain('Няма дыстанцый')
        const lineRequestsBeforeRefresh =
            getPersonProtocolLines.mock.calls.length
        await vi.advanceTimersByTimeAsync(5000)
        await flushPromises()
        expect(getEvent).toHaveBeenCalledTimes(2)
        expect(getPersonProtocolLines).toHaveBeenCalledTimes(
            lineRequestsBeforeRefresh + 1,
        )
        expect(getEventDistances).toHaveBeenCalledTimes(2)
        expect(wrapper.text()).toContain('Вынікі')
        expect(wrapper.find('.event-distance-parameters').exists()).toBe(true)
        expect(
            wrapper
                .get('.competition-details-card .event-processing-badge')
                .text(),
        ).toBe('Ready')
        expect(wrapper.text()).not.toContain('Пратакол гатовы.')

        await vi.advanceTimersByTimeAsync(5000)
        expect(getEvent).toHaveBeenCalledTimes(2)
        wrapper.unmount()
    })

    it('keeps one status request in flight when responses are delayed', async () => {
        vi.useFakeTimers()
        auth.isAuthenticated = true
        getEvent.mockReset()
        getEventDistances.mockResolvedValue([])
        let completeRefresh!: (value: unknown) => void
        const delayedRefresh = new Promise((resolve) => {
            completeRefresh = resolve
        })
        const base = {
            id: '42',
            competitionId: '9',
            name: 'Этап',
            description: '',
            date: '2026-05-10',
            participantsCount: 0,
        }
        getEvent.mockResolvedValueOnce({ ...base, processingStatus: 'parsing' })
        getEvent.mockReturnValueOnce(delayedRefresh)
        getEvent.mockResolvedValue({ ...base, processingStatus: 'identifying' })

        const wrapper = mount(EventViewPage, {
            global: { plugins: [PrimeVue] },
        })
        await flushPromises()
        await vi.advanceTimersByTimeAsync(10_000)
        expect(getEvent).toHaveBeenCalledTimes(2)

        completeRefresh({ ...base, processingStatus: 'ready' })
        await flushPromises()
        expect(wrapper.text()).toContain('Вынікі')
        await vi.advanceTimersByTimeAsync(5000)
        expect(getEvent).toHaveBeenCalledTimes(2)
        wrapper.unmount()
    })

    it('does not load distances after a pending status request resolves on unmount', async () => {
        vi.useFakeTimers()
        auth.isAuthenticated = true
        getEvent.mockReset()
        getEventDistances.mockReset().mockResolvedValue([])
        let completeRefresh!: (value: unknown) => void
        getEvent
            .mockResolvedValueOnce({
                id: '42',
                competitionId: '9',
                name: 'Этап',
                date: '2026-05-10',
                processingStatus: 'parsing',
            })
            .mockReturnValueOnce(
                new Promise((resolve) => {
                    completeRefresh = resolve
                }),
            )

        const wrapper = mount(EventViewPage, {
            global: { plugins: [PrimeVue] },
        })
        await flushPromises()
        await vi.advanceTimersByTimeAsync(5000)
        wrapper.unmount()
        completeRefresh({ id: '42', processingStatus: 'ready' })
        await flushPromises()

        expect(getEventDistances).toHaveBeenCalledTimes(1)
    })

    it.each([
        'parsingError',
        'identifyingError',
        'fillingBirthYearsError',
        'rebuildingRanksError',
    ] as const)(
        'stops polling on %s and shows the safe message',
        async (status) => {
            vi.useFakeTimers()
            auth.isAuthenticated = true
            getEvent.mockReset()
            getEventDistances.mockResolvedValue([])
            getEvent
                .mockResolvedValueOnce({
                    id: '42',
                    competitionId: '9',
                    name: 'Этап',
                    description: 'Апісанне',
                    date: '2026-05-10',
                    participantsCount: 0,
                    processingStatus: 'parsing',
                })
                .mockResolvedValueOnce({
                    id: '42',
                    competitionId: '9',
                    name: 'Этап',
                    description: 'Апісанне',
                    date: '2026-05-10',
                    participantsCount: 0,
                    processingStatus: status,
                    errorMessage: 'Апрацоўка спынена.',
                })

            const wrapper = mount(EventViewPage, {
                global: { plugins: [PrimeVue] },
            })
            await flushPromises()
            await vi.advanceTimersByTimeAsync(5000)
            await flushPromises()

            expect(wrapper.text()).toContain('Апрацоўка спынена.')
            expect(wrapper.text()).not.toContain('Няма дыстанцый')
            await vi.advanceTimersByTimeAsync(5000)
            expect(getEvent).toHaveBeenCalledTimes(2)
            wrapper.unmount()
        },
    )

    it('retries loading finished results after a temporary failure', async () => {
        vi.useFakeTimers()
        auth.isAuthenticated = true
        getEvent.mockReset()
        getEventDistances.mockReset()
        getEvent
            .mockResolvedValueOnce({
                id: '42',
                competitionId: '9',
                name: 'Этап',
                description: 'Апісанне',
                date: '2026-05-10',
                participantsCount: 0,
                processingStatus: 'parsing',
            })
            .mockResolvedValue({
                id: '42',
                competitionId: '9',
                name: 'Этап',
                description: 'Апісанне',
                date: '2026-05-10',
                participantsCount: 0,
                processingStatus: 'ready',
            })
        getEventDistances
            .mockResolvedValueOnce([])
            .mockRejectedValueOnce(new Error('Temporary failure'))
            .mockResolvedValueOnce([])

        const wrapper = mount(EventViewPage, {
            global: { plugins: [PrimeVue] },
        })
        await flushPromises()
        await vi.advanceTimersByTimeAsync(5000)
        await flushPromises()
        expect(wrapper.text()).toContain('Паўторная спроба')
        expect(wrapper.text()).not.toContain('Няма дыстанцый')

        await vi.advanceTimersByTimeAsync(5000)
        await flushPromises()
        expect(getEventDistances).toHaveBeenCalledTimes(3)
        expect(wrapper.text()).not.toContain('Паўторная спроба')
        wrapper.unmount()
    })

    it('cleans the processing timer up when leaving the page', async () => {
        vi.useFakeTimers()
        auth.isAuthenticated = true
        getEvent.mockReset()
        getEvent.mockResolvedValue({
            id: '42',
            competitionId: '9',
            name: 'Этап',
            description: 'Апісанне',
            date: '2026-05-10',
            participantsCount: 1,
            processingStatus: 'parsing',
        })

        const wrapper = mount(EventViewPage, {
            global: { plugins: [PrimeVue] },
        })
        await flushPromises()
        wrapper.unmount()
        await vi.advanceTimersByTimeAsync(5000)

        expect(getEvent).toHaveBeenCalledTimes(1)
    })

    it('shows the linked group details and updates them when the group changes', async () => {
        mockEventDistances([
            {
                id: '7',
                eventId: '42',
                groupName: 'М21',
                length: 2600,
                points: 26,
                disqual: false,
            },
            {
                id: '8',
                eventId: '42',
                groupName: 'Ж21',
                length: 3100,
                points: 18,
                disqual: false,
            },
        ])
        route.query = { distanceId: '8' }

        const wrapper = mount(EventViewPage, {
            global: { plugins: [PrimeVue] },
        })
        await flushPromises()

        expect(wrapper.get('.event-distance-parameters').text()).toBe(
            'Даўжыня: 3,1 км · 18 КП',
        )
        expect(getPersonProtocolLines).toHaveBeenLastCalledWith(
            expect.objectContaining({ distanceId: '8' }),
        )

        const selector = wrapper.findComponent(Select)
        selector.vm.$emit('update:modelValue', '7')
        selector.vm.$emit('change')
        await flushPromises()

        expect(wrapper.get('.event-distance-parameters').text()).toBe(
            'Даўжыня: 2,6 км · 26 КП',
        )
        expect(getPersonProtocolLines).toHaveBeenLastCalledWith(
            expect.objectContaining({ distanceId: '7' }),
        )
        expect(getEventDistances).toHaveBeenCalledTimes(1)
    })

    it('hides details without a distance and displays zero values', async () => {
        mockEventDistances([])
        const empty = mount(EventViewPage, {
            global: { plugins: [PrimeVue] },
        })
        await flushPromises()

        expect(empty.text()).toContain('Няма дыстанцый.')
        expect(empty.find('.event-distance-parameters').exists()).toBe(false)
        empty.unmount()

        mockEventDistances([
            {
                id: '7',
                eventId: '42',
                groupName: 'М21',
                length: 0,
                points: 0,
                disqual: false,
            },
        ])
        const zero = mount(EventViewPage, {
            global: { plugins: [PrimeVue] },
        })
        await flushPromises()

        expect(zero.get('.event-distance-parameters').text()).toBe(
            'Даўжыня: 0 км · 0 КП',
        )
    })
})
