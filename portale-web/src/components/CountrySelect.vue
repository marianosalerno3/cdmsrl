<script setup>
import { useCountries } from '@/lib/countries'

defineProps({
  modelValue: { type: String, default: '' },
  label: { type: String, required: true },
  placeholder: { type: String, default: '' },
  required: { type: Boolean, default: false },
})
defineEmits(['update:modelValue'])

const { options } = useCountries()
</script>

<template>
  <div>
    <label class="label">{{ label }}</label>
    <select
      class="field"
      :required="required"
      :value="modelValue"
      @change="$emit('update:modelValue', $event.target.value)"
    >
      <option value="">{{ placeholder }}</option>
      <option v-for="c in options" :key="c.code" :value="c.code">{{ c.name }}</option>
    </select>
  </div>
</template>
