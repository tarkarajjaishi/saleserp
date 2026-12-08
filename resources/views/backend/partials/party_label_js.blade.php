{{-- Shared customer/biller/supplier label, mirrored by party_label() in app/Helpers/helpers.php.
     "Name (phone)" when a phone number exists, otherwise just "Name". --}}
<script>
    window.partyLabel = window.partyLabel || function (party, phone) {
        var name = party;
        if (party !== null && typeof party === 'object') {
            name = party.name;
            phone = party.phone_number;
        }
        name = (name === null || name === undefined) ? '' : String(name).trim();
        phone = (phone === null || phone === undefined) ? '' : String(phone).trim();
        return phone !== '' ? name + ' (' + phone + ')' : name;
    };
</script>
