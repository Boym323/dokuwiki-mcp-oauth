"""Read-only official upstream discovery; no automatic authorization."""
import json
from upstream_fixture import discover

if __name__ == "__main__":
    print(json.dumps(discover("latest"),sort_keys=True))
