<script setup>
import AsideMenuItem from "@/components/AsideMenuItem.vue";
import { ref, computed } from 'vue';
import { can } from '@/utils/permissions';

const props = defineProps({
  isDropdownList: Boolean,
  isAsideXlExpanded: Boolean,
  level: {
    type: Number,
    default: 0,
  },
  menu: {
    type: Array,
    required: true,
  },
});


const isItemVisible = (i) => {
  if (i.permission) {
    return can(i.permission);
  }
  if (i.menu) {
    return i.menu.some(isItemVisible);
  }
  return !i.resource || can(i.resource + '_list');
};

const filteredMenu = computed(() => props.menu.filter(isItemVisible));

const emit = defineEmits(["menu-click", "dropdown-active"]);

const menuClick = (event, item) => {
  emit("menu-click", event, item);
};

const dropdownActive = (event, item) => {
  emit("dropdown-active", event, item);
}
</script>

<template>
  <ul>
    <AsideMenuItem v-for="(item, index) in filteredMenu" :key="index" :item="item" :is-dropdown-list="isDropdownList"
      :level="level" :is-aside-xl-expanded="isAsideXlExpanded" @menu-click="menuClick" @dropdown-active="dropdownActive" />
  </ul>
</template>
