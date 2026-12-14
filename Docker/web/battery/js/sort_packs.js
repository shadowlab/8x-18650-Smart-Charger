groupBatteries = function(batteries: Battery[], series: number, parallel = 0) {
    const sum = batteries.reduce((a, b) => a + Number(b.mAh), 0);
    // tslint:disable-next-line:prefer-const
    let initial = new Array(series)
      .fill(undefined)
      .map(sa => (sa = {}, sa.sum = 0, sa.batteries = [], sa));

    return batteries.sort((a, b) => Number(b.mAh - a.mAh))
      .reduce((groups, battery) => {
        // console.log(groups);
        const group = groups.reduce((p, c) => p.sum < c.sum ? p : c);
        if (group.batteries.length < parallel || parallel === 0) {
          group.batteries.push(battery);
          group.sum += Number(battery.mAh);
        }
        return groups;
      }, initial);
  };