{{-- What the Daily Sheet adds inside the shared Record payment dialog (admin/bookings/_payment-modal, $payExtra): "Against invoice", then "Share with other rooms". --}}
@include('admin.sheet._pay-invoice')
@canroute('admin.sheet.payments.split')
@include('admin.sheet._pay-share')
@endcanroute
