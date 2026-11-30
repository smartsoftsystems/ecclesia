<script setup>
import EntityForm from './EntityForm.vue'
import Modal from './Modal.vue'

defineProps({ open: Boolean, title: String, entity: String, record: Object, fixed: Object, hide: Array, size: String })
const emit = defineEmits(['close', 'saved'])
</script>

<template>
  <Modal :open="open" :title="title" :size="size || 'lg'" @close="emit('close')">
    <EntityForm v-if="open" :entity="entity" :record="record" :fixed="fixed || {}" :hide="hide || []"
      @cancel="emit('close')" @saved="(r) => { emit('saved', r); emit('close') }" />
  </Modal>
</template>
