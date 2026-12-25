<script setup lang="ts">
import { ref, watch } from 'vue'
import DatePicker from 'primevue/datepicker'
import { formatDate, parseDate } from './dateFilterModels'

const props = withDefaults(
    defineProps<{
        modelValue: string
        inputId: string
        label: string
        error?: string
        required?: boolean
        disabled?: boolean
        minDate?: string
    }>(),
    { disabled: false, error: '', minDate: '', required: false },
)

const inputValue = ref(parseDate(props.modelValue))

const emit = defineEmits<{
    'update:modelValue': [value: string]
}>()

watch(
    () => props.modelValue,
    (value) => {
        inputValue.value = parseDate(value)
    },
)

function onInput(
    value: Date | Date[] | Array<Date | null> | null | undefined,
): void {
    if (!(value instanceof Date)) {
        inputValue.value = null
        emit('update:modelValue', '')
        return
    }

    inputValue.value = value
    emit('update:modelValue', formatDate(value))
}
</script>

<template>
    <div class="filter-field">
        <label :for="inputId">{{ label }}</label>
        <DatePicker
            v-model="inputValue"
            :input-id="inputId"
            :disabled="disabled"
            :min-date="parseDate(minDate) ?? undefined"
            :required="required"
            date-format="yy-mm-dd"
            placeholder="YYYY-MM-DD"
            show-icon
            @update:model-value="onInput"
        />
        <small v-if="error" class="field-error">{{ error }}</small>
    </div>
</template>
