<x-mail::message>
# Join {{ $companyName }} on Ductworkos

You were invited as a {{ $role }}.

<x-mail::button :url="$acceptUrl">
Accept the invitation
</x-mail::button>

This link expires {{ $expiresAt }} and can be used once.
</x-mail::message>
