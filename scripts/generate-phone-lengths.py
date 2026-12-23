"""Maintainer-only: pip install phonenumbers==9.0.46 and run from project root.

phonenumbers mirrors Google's Apache-2.0 libphonenumber metadata. Bundle only
country calling codes and possible *national* lengths (not local-only lengths).
No customer phone numbers or remote lookups are used.
"""
import json
from pathlib import Path
from phonenumbers import PhoneMetadata, SUPPORTED_REGIONS, __version__

plans = {}
for iso in sorted(SUPPORTED_REGIONS):
    m = PhoneMetadata.metadata_for_region(iso)
    plans[iso] = {"dial": f"+{m.country_code}", "lengths": list(m.general_desc.possible_length)}
Path("resources/data/phone/plans.json").write_text(json.dumps({"source": f"phonenumbers {__version__}", "countries": plans}, indent=1) + "\n")
