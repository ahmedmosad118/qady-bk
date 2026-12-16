<script setup>
import { PhMapPin, PhPhone } from '@phosphor-icons/vue'
const logoSrc = `${import.meta.env.BASE_URL}logo.png`
</script>

<template>
  <footer
    id="footer-about"
    class="border-t px-4 py-12 pb-28 sm:px-6 md:pb-12"
    style="border-color: var(--rule); background-color: #162133; color: #FAF8F4;"
  >
    <div class="mx-auto grid max-w-7xl gap-8 md:grid-cols-12">
      <div class="md:col-span-5">
        <div class="flex items-center gap-3">
          <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white p-1.5 ring-1 ring-[#C99A3E]/40">
            <img :src="logoSrc" alt="شعار مكتبة دار القاضي" class="h-full w-full object-contain" />
          </div>
          <div>
            <span class="block text-base font-bold leading-snug sm:text-lg">أكبر مكتبة متخصصة في القانون في مصر… مكتبة القاضي!</span>
          </div>
        </div>

        <ul class="mt-4 space-y-1 text-xs font-semibold text-[#C99A3E]/95 sm:text-sm">
          <li>بتدور على كتاب قانوني معين؟</li>
          <li>محتاج رسالة ماجستير أو دكتوراه؟</li>
          <li>عايز مرجع موثوق يساعدك في دراستك أو شغلك القانوني؟</li>
        </ul>

        <p class="mt-3 max-w-lg text-xs leading-relaxed text-white/80 sm:text-sm">
          في مكتبة القاضي هتلاقي مجموعة مميزة من الكتب والمراجع القانونية، ورسائل الماجستير والدكتوراه، بخبرة تمتد لأكثر من 30 عامًا في خدمة القانون وأهله. 👨‍⚖️📚
        </p>

        <p class="mt-2.5 text-xs font-bold text-white/95 sm:text-sm">
          لأننا مؤمنين إن المرجع الصح… هو أول خطوة في طريق النجاح. ⚖️📖
        </p>
      </div>

      <div class="md:col-span-3">
        <h4 class="text-sm font-bold text-[#C99A3E]">روابط سريعة</h4>
        <ul class="mt-3 space-y-2 text-sm text-white/80">
          <li><RouterLink to="/#categories" class="transition-colors hover:text-white">الأقسام القانونية</RouterLink></li>
          <li><RouterLink :to="{ name: 'category' }" class="transition-colors hover:text-white">الفهرس الكامل</RouterLink></li>
          <li><RouterLink :to="{ path: '/', hash: '#about' }" class="transition-colors hover:text-white">عن المكتبة</RouterLink></li>
          <li><RouterLink to="/auth" class="transition-colors hover:text-[#C99A3E]">حسابي / تسجيل الدخول</RouterLink></li>
        </ul>
      </div>

      <div class="md:col-span-4">
        <h4 class="text-sm font-bold text-[#C99A3E]">التواصل والمقر</h4>
        <ul class="mt-3 space-y-2.5 text-sm text-white/80">
          <li class="flex items-start gap-2">
            <PhMapPin weight="fill" class="mt-0.5 shrink-0 text-[#C99A3E]" aria-hidden="true" />
            <span>العنوان: 29 شارع عبد الخالق ثروت – وسط البلد – القاهرة</span>
          </li>
          <li>
            <a href="tel:01229619599" class="inline-flex items-center gap-2 transition-colors hover:text-white">
              <PhPhone weight="fill" class="text-[#C99A3E]" aria-hidden="true" />
              <span>للتواصل: <span dir="ltr">01229619599</span></span>
            </a>
          </li>
        </ul>
      </div>
    </div>

    <div class="mx-auto mt-10 flex max-w-7xl flex-col items-center justify-between gap-3 border-t border-white/10 pt-6 text-xs text-white/60 sm:flex-row">
      <p>© 2026 <a href="https://wa.me/201122348365" target="_blank" rel="noopener noreferrer" class="font-semibold text-white/85 underline-offset-4 transition-colors hover:text-[#C99A3E] hover:underline">DY Solutions</a>. جميع الحقوق محفوظة.</p>
      <p>طبعات محققة · تجليد فاخر · شحن لجميع المحافظات</p>
    </div>
  </footer>
</template>
